<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Executed stock movements are immutable by design: there is deliberately
 * no updateMovement()/deleteMovement() here (and no corresponding
 * controller actions/routes) - a correction is made by recording a new,
 * reversing movement, never by editing or deleting history.
 */
class StockMovementModel extends Model
{
    protected $table          = 'stock_movements';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $allowedFields = [
        'product_id',
        'type',
        'quantity',
        'note',
        'created_by',
    ];

    protected $validationRules = [
        // Not a real column rule; kept for consistency with the other
        // models' {id} placeholder pattern, even though nothing here
        // currently needs it.
        'id'         => 'permit_empty|integer',
        'product_id' => 'required|integer|is_not_unique[products.id]',
        'type'       => 'required|in_list[in,out]',
        'quantity'   => 'required|integer|greater_than[0]',
        'note'       => 'permit_empty|max_length[255]',
        'created_by' => 'required|integer|is_not_unique[users.id]',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    protected ProductModel $productModel;
    protected BranchModel $branchModel;

    public function __construct()
    {
        parent::__construct();

        $this->productModel = new ProductModel();
        $this->branchModel  = new BranchModel();
    }

    /**
     * Creates a stock movement and applies its effect to the product's
     * quantity inside a single transaction. Rejects the request (no writes
     * committed) if it would drive the product's quantity below 0.
     *
     * @return int|false Insert ID on success, false on validation/rejection.
     */
    public function createMovement(array $data)
    {
        if (! $this->validate($data)) {
            return false;
        }

        $product = $this->productModel->find((int) $data['product_id']);

        if ($product === null) {
            return false;
        }

        // Branch Lifecycle Policy (INACTIVE BRANCH POLICY - Stock: Cannot
        // create Stock Movements): re-derived from the product's own
        // branch_id, never trusted from the request, so this is the single
        // non-bypassable gate for both the Inventory Manager's explicit
        // branch-picker flow and the Branch Manager's session-scoped fast
        // path (StockMovementController::create()/store()).
        if (! $this->branchModel->isActive((int) $product['branch_id'])) {
            $this->ensureValidation();
            $this->validation->setError('product_id', "This product's branch is inactive; stock movements are disabled.");

            return false;
        }

        $newQuantity = $this->applyMovement((int) $product['quantity'], $data['type'], (int) $data['quantity']);

        if ($newQuantity === null) {
            $this->rejectInsufficientStock((int) $product['quantity'], (int) $data['quantity']);

            return false;
        }

        $this->db->transStart();

        $id = $this->insert($data);
        $this->productModel->update($product['id'], ['quantity' => $newQuantity]);

        $this->db->transComplete();

        return $this->db->transStatus() ? $id : false;
    }

    /**
     * All stock movements with product and user names resolved via join,
     * for display, optionally filtered by product search, movement type,
     * branch (via the product's branch - stock_movements has no branch_id
     * column of its own), and/or a created_at date range. All filters are
     * optional and combine with AND; an empty $filters array returns
     * every movement.
     *
     * @param array{search?: string|null, type?: string|null, branch_id?: string|null, date_from?: string|null, date_to?: string|null} $filters
     */
    public function getAllWithDetails(array $filters = []): array
    {
        helper('filter');

        $builder = $this->select('stock_movements.id, stock_movements.type, stock_movements.quantity, stock_movements.note, stock_movements.created_at, products.name AS product_name, branches.name AS branch_name, users.name AS user_name')
            ->join('products', 'products.id = stock_movements.product_id', 'left')
            ->join('branches', 'branches.id = products.branch_id', 'left')
            ->join('users', 'users.id = stock_movements.created_by', 'left');

        if (! empty($filters['search'])) {
            $builder->like('products.name', $filters['search']);
        }

        if (! empty($filters['type'])) {
            $builder->where('stock_movements.type', $filters['type']);
        }

        if (! empty($filters['branch_id'])) {
            $builder->where('products.branch_id', $filters['branch_id']);
        }

        if (! empty($filters['date_from']) && is_valid_filter_date($filters['date_from'])) {
            $builder->where('stock_movements.created_at >=', $filters['date_from'] . ' 00:00:00');
        }

        if (! empty($filters['date_to']) && is_valid_filter_date($filters['date_to'])) {
            $builder->where('stock_movements.created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        return $builder->orderBy('stock_movements.id', 'DESC')->findAll();
    }

    /**
     * Latest stock movements with product and user names resolved via join,
     * for display (e.g. dashboard "Recent Stock Movements" table),
     * optionally restricted to a single branch (via the product it moves -
     * stock_movements has no branch_id column of its own).
     */
    public function getRecent(int $limit = 5, ?int $branchId = null): array
    {
        $builder = $this->select('stock_movements.id, stock_movements.type, stock_movements.quantity, stock_movements.note, stock_movements.created_at, products.name AS product_name, branches.name AS branch_name, users.name AS user_name')
            ->join('products', 'products.id = stock_movements.product_id', 'left')
            ->join('branches', 'branches.id = products.branch_id', 'left')
            ->join('users', 'users.id = stock_movements.created_by', 'left');

        if ($branchId !== null) {
            $builder->where('products.branch_id', $branchId);
        }

        return $builder->orderBy('stock_movements.created_at', 'DESC')
            ->findAll($limit);
    }

    /**
     * Count of stock movements belonging to a single branch (via the
     * product each movement moves).
     */
    public function countByBranch(int $branchId): int
    {
        return $this->join('products', 'products.id = stock_movements.product_id', 'left')
            ->where('products.branch_id', $branchId)
            ->countAllResults();
    }

    /**
     * Computes the resulting quantity after applying a movement, or null
     * if it would drive the quantity below 0 (which must be rejected).
     */
    private function applyMovement(int $currentQuantity, string $type, int $movementQuantity): ?int
    {
        $newQuantity = $type === 'in'
            ? $currentQuantity + $movementQuantity
            : $currentQuantity - $movementQuantity;

        return $newQuantity < 0 ? null : $newQuantity;
    }

    private function rejectInsufficientStock(int $available, int $requested): void
    {
        $this->ensureValidation();
        $this->validation->setError(
            'quantity',
            "Insufficient stock: only {$available} unit(s) available, cannot remove {$requested}.",
        );
    }
}
