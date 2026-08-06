<?php

namespace App\Models;

use CodeIgniter\Model;

class ProductModel extends Model
{
    protected $table          = 'products';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $allowedFields = [
        'name',
        'category_id',
        'sku',
        'price',
        'branch_id',
        'quantity',
        'status',
    ];

    protected $validationRules = [
        // Not a real column rule; required so the {id} placeholder in the
        // sku rule below can resolve when ProductController::update() passes
        // 'id' in the data array to exclude the current row from is_unique.
        'id'          => 'permit_empty|integer',
        'name'        => 'required|max_length[150]',
        'category_id' => 'required|integer|is_not_unique[categories.id]',
        // Never user-provided (see createProduct()/updateProduct(), which
        // unset any posted 'sku' before this runs) - permit_empty because
        // it's genuinely absent from the array at create time, until the
        // product's own new id is known. is_unique stays as a second line
        // of defense behind the database's own UNIQUE index on this column.
        'sku'         => 'permit_empty|max_length[100]|is_unique[products.sku,id,{id}]',
        'price'       => 'required|decimal|greater_than_equal_to[0]',
        // Existence only - "must also be active" is checked separately in
        // createProduct()/updateProduct() (see guardActiveBranch()), since
        // is_not_unique can't express a second-column condition.
        'branch_id'   => 'required|integer|is_not_unique[branches.id]',
        'quantity'    => 'required|integer|greater_than_equal_to[0]',
        'status'      => 'required|in_list[active,inactive]',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    protected BranchModel $branchModel;

    public function __construct()
    {
        parent::__construct();

        $this->branchModel = new BranchModel();
    }

    /**
     * Creates a new product. Always starts at quantity 0 regardless of
     * what (if anything) was posted - stock is only ever established
     * afterwards through a Stock Movement (Stock IN), never silently set
     * via this form. Also validates the branch is not just any existing
     * branch but an active one.
     *
     * SKU is never accepted from the caller - any posted 'sku' is dropped
     * before validation even runs. Instead: insert the row first, read back
     * its own new id, and derive the permanent SKU from that id alone
     * ('PRD-{id padded to 6 digits}') - a value that can never collide
     * (ids are unique by definition) and never changes afterwards, since it
     * depends on nothing but the immutable primary key. Insert and the
     * follow-up SKU update happen in one transaction: if generating/saving
     * the SKU ever fails, the whole product creation rolls back rather than
     * leaving a row with no SKU.
     *
     * @return int|false Insert ID on success, false on validation/insert/SKU failure.
     */
    public function createProduct(array $data)
    {
        $data['quantity'] = 0;
        unset($data['sku']);

        // Run standard field validation first so every applicable error
        // (name, category, price, ...) is collected together, then fold in
        // the active-branch check rather than short-circuiting on it alone
        // - same reasoning as UserModel::createUser()'s password check.
        $isValid = $this->validate($data) && $this->guardActiveBranch($data['branch_id'] ?? null);

        if (! $isValid) {
            return false;
        }

        $this->db->transStart();

        $productId = $this->insert($data);

        if ($productId === false) {
            $this->db->transRollback();

            return false;
        }

        $sku = $this->generateSkuFor((int) $productId);
        $this->update($productId, ['sku' => $sku]);

        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return false;
        }

        return $productId;
    }

    /**
     * Updates an existing product's name/category/branch/price/status.
     * Quantity is deliberately never accepted here - see createProduct();
     * stock changes must go through Stock Movements. SKU is likewise never
     * accepted (or regenerated) here - it's permanent from creation onward,
     * so any posted 'sku' key is dropped before it ever reaches the
     * database, regardless of what else changed (name, category, branch).
     */
    public function updateProduct(int $id, array $data): bool
    {
        $data['id'] = $id;
        unset($data['quantity'], $data['sku']);

        $isValid = $this->validate($data) && $this->guardActiveBranch($data['branch_id'] ?? null);

        if (! $isValid) {
            return false;
        }

        return $this->update($id, $data);
    }

    /**
     * The permanent SKU for a product id: 'PRD-' + that id, zero-padded to
     * 6 digits. Deliberately derived from nothing but the immutable primary
     * key - never the product's name/category/branch/any user-entered
     * text, all of which can change after creation and would make the SKU
     * unstable or collision-prone if used instead.
     */
    private function generateSkuFor(int $productId): string
    {
        return 'PRD-' . str_pad((string) $productId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Whether $branchId both exists and is active - Branch Lifecycle
     * Policy's central BranchModel::isActive() check, applied here for
     * Products (Cannot Create/Cannot Edit/Cannot Assign to an inactive
     * branch). On failure, populates $this->errors() with a branch_id
     * error exactly like a normal validation failure, so the controller's
     * existing withInput()->with('errors', ...) handling needs no special
     * case for this check versus any other validation rule.
     */
    private function guardActiveBranch($branchId): bool
    {
        $branchId = $branchId !== null && $branchId !== '' ? (int) $branchId : null;

        if ($this->branchModel->isActive($branchId)) {
            return true;
        }

        $this->ensureValidation();
        $this->validation->setError('branch_id', 'Select a valid, active branch.');

        return false;
    }

    /**
     * Products with category and branch names resolved via join, for
     * display, optionally filtered by name search, category, branch,
     * and/or status. All filters are optional and combine with AND;
     * an empty $filters array returns every product. An optional $limit
     * caps the number of rows (e.g. the Reports page's compact product
     * summary); omitted, every matching product is returned.
     *
     * @param array{search?: string|null, category_id?: string|null, branch_id?: string|null, status?: string|null} $filters
     */
    public function getAllWithDetails(array $filters = [], ?int $limit = null): array
    {
        $builder = $this->select('products.id, products.name, products.sku, products.price, products.quantity, products.status, products.created_at, categories.name AS category_name, branches.name AS branch_name')
            ->join('categories', 'categories.id = products.category_id', 'left')
            ->join('branches', 'branches.id = products.branch_id', 'left');

        if (! empty($filters['search'])) {
            $builder->like('products.name', $filters['search']);
        }

        if (! empty($filters['category_id'])) {
            $builder->where('products.category_id', $filters['category_id']);
        }

        if (! empty($filters['branch_id'])) {
            $builder->where('products.branch_id', $filters['branch_id']);
        }

        if (! empty($filters['status'])) {
            $builder->where('products.status', $filters['status']);
        }

        $builder->orderBy('products.id', 'DESC');

        if ($limit !== null) {
            $builder->limit($limit);
        }

        return $builder->findAll();
    }

    /**
     * Sum of every matching product's quantity, optionally restricted to a
     * single branch - powers the Inventory Manager dashboard's "Total
     * Stock Quantity" KPI (global inventory, all branches, when
     * $branchId is null).
     */
    public function getTotalQuantity(?int $branchId = null): int
    {
        $builder = $this->selectSum('quantity', 'total_quantity');

        if ($branchId !== null) {
            $builder->where('branch_id', $branchId);
        }

        return (int) ($builder->get()->getRowArray()['total_quantity'] ?? 0);
    }

    /**
     * Count of products at or below $threshold (but above 0 - see
     * countOutOfStock() for the separate zero-stock count), optionally
     * restricted to a single branch.
     */
    public function countLowStock(int $threshold, ?int $branchId = null): int
    {
        $builder = $this->where('quantity <=', $threshold)->where('quantity >', 0);

        if ($branchId !== null) {
            $builder->where('branch_id', $branchId);
        }

        return $builder->countAllResults();
    }

    /**
     * Count of products with exactly 0 quantity, optionally restricted to
     * a single branch.
     */
    public function countOutOfStock(?int $branchId = null): int
    {
        $builder = $this->where('quantity', 0);

        if ($branchId !== null) {
            $builder->where('branch_id', $branchId);
        }

        return $builder->countAllResults();
    }
}
