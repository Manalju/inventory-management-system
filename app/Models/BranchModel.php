<?php

namespace App\Models;

use CodeIgniter\Model;

class BranchModel extends Model
{
    protected $table          = 'branches';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $allowedFields = ['name', 'location', 'status'];

    protected $validationRules = [
        // Not a real column rule; required so the {id} placeholder in the
        // name rule below can resolve when BranchController::update()
        // passes 'id' in the data array to exclude the current row.
        'id'       => 'permit_empty|integer',
        'name'     => 'required|max_length[100]|is_unique[branches.name,id,{id}]',
        'location' => 'required|max_length[255]',
        'status'   => 'required|in_list[active,inactive]',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    /**
     * Whether this branch is still referenced by any users, products,
     * or orders (direct branch_id foreign keys), or by any stock
     * movements (indirectly, via the products they belong to - the
     * stock_movements table has no branch_id column of its own).
     *
     * Deliberately checked here rather than relying on the database's
     * CASCADE foreign keys: products.branch_id and orders.branch_id are
     * both ON DELETE CASCADE, so without this check, deleting a branch
     * would silently wipe out its products/orders/stock movements
     * instead of failing.
     */
    public function isReferenced(int $id): bool
    {
        if ($this->db->table('users')->where('branch_id', $id)->countAllResults() > 0) {
            return true;
        }

        if ($this->db->table('products')->where('branch_id', $id)->countAllResults() > 0) {
            return true;
        }

        if ($this->db->table('orders')->where('branch_id', $id)->countAllResults() > 0) {
            return true;
        }

        $stockMovementCount = $this->db->table('stock_movements')
            ->join('products', 'products.id = stock_movements.product_id')
            ->where('products.branch_id', $id)
            ->countAllResults();

        return $stockMovementCount > 0;
    }

    /**
     * Deletes a branch, refusing (no write at all) if it's still
     * referenced anywhere.
     */
    public function deleteBranch(int $id): bool
    {
        if ($this->isReferenced($id)) {
            return false;
        }

        return $this->delete($id);
    }
}
