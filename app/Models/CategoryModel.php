<?php

namespace App\Models;

use CodeIgniter\Model;

class CategoryModel extends Model
{
    protected $table          = 'categories';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    protected $allowedFields = ['name', 'description', 'status'];

    protected $validationRules = [
        // Not a real column rule; required so the {id} placeholder in the
        // name rule below can resolve when CategoryController::update()
        // passes 'id' in the data array to exclude the current row.
        'id'          => 'permit_empty|integer',
        'name'        => 'required|max_length[100]|is_unique[categories.name,id,{id}]',
        'description' => 'permit_empty|max_length[1000]',
        // Not exposed on the create/edit forms (those predate this column);
        // defaults to 'active' at the database level. Kept permit_empty so
        // existing create()/update() calls (which never send it) still work.
        'status'      => 'permit_empty|in_list[active,inactive]',
    ];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    /**
     * Categories, newest first, optionally filtered by name search and/or
     * status, each with its products_count - the number of Products
     * currently assigned to it - resolved via a single LEFT JOIN +
     * COUNT/GROUP BY query rather than a per-category count query or
     * loading every product into PHP. COUNT(products.id) (not
     * COUNT(categories.id) or COUNT(*)) is what makes an unmatched LEFT
     * JOIN row correctly count as 0 instead of 1. Both filters are
     * optional and combine with AND when both are given; an empty
     * $filters array returns every category.
     *
     * @param array{search?: string|null, status?: string|null} $filters
     */
    public function getAllOrdered(array $filters = []): array
    {
        $builder = $this->select('categories.id, categories.name, categories.description, categories.status, categories.created_at')
            ->selectCount('products.id', 'products_count')
            ->join('products', 'products.category_id = categories.id', 'left')
            ->groupBy('categories.id')
            ->orderBy('categories.id', 'DESC');

        if (! empty($filters['search'])) {
            $builder->like('categories.name', $filters['search']);
        }

        if (! empty($filters['status'])) {
            $builder->where('categories.status', $filters['status']);
        }

        return $builder->findAll();
    }

    /**
     * Whether this category is still referenced by any products. Checked
     * here rather than relying on the database's foreign key: products.
     * category_id is ON DELETE CASCADE, so without this check, deleting a
     * category would silently wipe out its products instead of failing -
     * the same risk already found and fixed for branches
     * (see BranchModel::isReferenced()).
     */
    public function isReferenced(int $id): bool
    {
        return $this->db->table('products')->where('category_id', $id)->countAllResults() > 0;
    }

    /**
     * Deletes a category, refusing (no write at all) if it's still
     * referenced by any product.
     */
    public function deleteCategory(int $id): bool
    {
        if ($this->isReferenced($id)) {
            return false;
        }

        return $this->delete($id);
    }
}
