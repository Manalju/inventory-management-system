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
     * Permanently deletes a branch AND every row that depends on it -
     * users (Staff/Branch Manager only), products, orders, order_items,
     * and stock_movements - inside one transaction. Irreversible: unlike
     * the old (removed) isReferenced()-gated version, this never refuses
     * to run because a branch has history - Active/Inactive (see
     * isActive()/activeBranches()/deactivate() below) is now the only
     * way to take a branch offline without losing its data.
     *
     * Deletion order matches the verified foreign-key graph exactly
     * (branches.branch_id/products.branch_id/orders.branch_id are all
     * ON DELETE CASCADE; orders.product_id (legacy mirror) and
     * order_items/stock_movements' product_id are also CASCADE;
     * orders.created_by and stock_movements.created_by are CASCADE;
     * orders.{submitted,approved,rejected,packed,shipped,delivered,
     * cancelled}_by are SET NULL) - children before parents, and users
     * last (after their own orders/movements are already gone), so no
     * CASCADE ever fires unexpectedly and no FK error is possible:
     *
     *   1. order_items for this branch's orders
     *   2. stock_movements for this branch's products
     *   3. orders for this branch (explicit, so the legacy
     *      orders.product_id CASCADE from step 4 is never what actually
     *      removes an order)
     *   4. products for this branch
     *   5. Staff/Branch Manager users (role_id 2/3) for this branch -
     *      never Admin/Inventory Manager, regardless of their branch_id
     *   6. any Admin/Inventory Manager still pointing at this branch is
     *      DETACHED (branch_id -> NULL), never deleted - must happen
     *      before step 7 or users.branch_id's own CASCADE would delete
     *      them too
     *   7. the branch row itself
     *
     * Steps 1 and 2 are technically redundant with their own already-
     * verified ON DELETE CASCADE (from orders and products respectively)
     * - deleted explicitly anyway, the same defensive convention already
     * used by OrderModel::deleteOrder() ("so this doesn't depend
     * silently on that").
     */
    public function deleteBranch(int $id): bool
    {
        $this->db->transStart();

        $orderIds = array_column(
            $this->db->table('orders')->select('id')->where('branch_id', $id)->get()->getResultArray(),
            'id'
        );

        $productIds = array_column(
            $this->db->table('products')->select('id')->where('branch_id', $id)->get()->getResultArray(),
            'id'
        );

        if ($orderIds !== []) {
            $this->db->table('order_items')->whereIn('order_id', $orderIds)->delete();
        }

        if ($productIds !== []) {
            $this->db->table('stock_movements')->whereIn('product_id', $productIds)->delete();
        }

        $this->db->table('orders')->where('branch_id', $id)->delete();
        $this->db->table('products')->where('branch_id', $id)->delete();

        // Only branch-scoped roles (2 = Staff, 3 = Branch Manager).
        $this->db->table('users')->where('branch_id', $id)->whereIn('role_id', [2, 3])->delete();

        // Detach, never delete, any Admin/Inventory Manager still
        // pointing at this branch - before deleting the branch row.
        $this->db->table('users')->where('branch_id', $id)->whereNotIn('role_id', [2, 3])->update(['branch_id' => null]);

        $this->delete($id);

        $this->db->transComplete();

        return (bool) $this->db->transStatus();
    }

    /**
     * The single, centralized source of truth for "is this branch
     * currently open for operations?" - every other part of the Branch
     * Lifecycle Policy (login, order/product/stock-movement create/edit/
     * transition, user assignment, dropdowns) calls this rather than
     * re-reading branches.status directly, so the active/inactive rule
     * itself only ever lives in one place. A null/nonexistent branch id is
     * never active.
     */
    public function isActive(?int $branchId): bool
    {
        if ($branchId === null) {
            return false;
        }

        $branch = $this->find($branchId);

        return $branch !== null && $branch['status'] === 'active';
    }

    /**
     * Every active branch, alphabetically - the standard source for any
     * "assign/select a branch" dropdown (Create/Edit User, Product, Stock
     * Movement branch-selection step, ...) so an inactive branch is never
     * offered as a choice for new operational activity. Historical/display
     * listings (Branches page itself, Reports, order/product/stock
     * history) must keep using findAll()/getAllWithDetails() instead - they
     * need every branch, active or not.
     */
    public function activeBranches(): array
    {
        return $this->where('status', 'active')->orderBy('name', 'ASC')->findAll();
    }

    /**
     * Sets a branch to Inactive - the "Deactivate" side of the Smart
     * Delete workflow (see BranchController::delete()/deactivate()): used
     * whenever a branch has historical/operational data and so cannot be
     * hard-deleted, but must stop accepting new operational activity.
     * Every users/products/orders/stock_movements row referencing this
     * branch is left completely untouched - deactivating only ever changes
     * this one status column.
     */
    public function deactivate(int $id): bool
    {
        return $this->update($id, ['status' => 'inactive']);
    }
}
