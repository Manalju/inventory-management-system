<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\CategoryModel;
use App\Models\ProductModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ProductController extends BaseController
{
    protected ProductModel $productModel;
    protected CategoryModel $categoryModel;
    protected BranchModel $branchModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->productModel  = new ProductModel();
        $this->categoryModel = new CategoryModel();
        $this->branchModel   = new BranchModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $scope = branch_scope_id();

        $filters = [
            'search'      => $this->request->getGet('search'),
            'category_id' => $this->request->getGet('category_id'),
            // Non-admins are locked to their own branch regardless of what
            // is in the query string; only Admin's own filter choice (or
            // "all branches") is honored.
            'branch_id'   => $scope ?? $this->request->getGet('branch_id'),
            'status'      => $this->request->getGet('status'),
        ];

        $data = [
            'activePage' => 'products',
            'title'      => 'Products',
            'products'   => $this->productModel->getAllWithDetails($filters),
            'categories' => $this->categoryModel->findAll(),
            'branches'   => $this->branchesForScope($scope),
            'filters'    => $filters,
        ];

        return view('products/index', $data);
    }

    /**
     * Shows the create form on GET, processes submission on POST.
     */
    public function create()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        // Branch Lifecycle Policy (INACTIVE BRANCH POLICY - Products:
        // Cannot Create): a branch-scoped session (Branch Manager) whose
        // own branch has gone inactive is redirected before the form even
        // renders, rather than left to discover it only after submitting
        // (the actual, non-bypassable enforcement is
        // ProductModel::guardActiveBranch(), called from store()/update()
        // regardless of this check).
        if (! branch_scope_is_active()) {
            return redirect()->to('/products')->with('error', 'Your branch is inactive. Product operations are disabled.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->store();
        }

        $data = [
            'activePage' => 'products',
            'title'      => 'Create Product',
            // Only active categories are offered when assigning a NEW
            // product - an inactive category is being retired, not a valid
            // choice going forward. Edit deliberately doesn't apply this
            // same restriction (see edit() below) so a product already
            // assigned to a category that's since gone inactive still
            // shows and keeps that assignment correctly.
            'categories' => $this->categoryModel->where('status', 'active')->findAll(),
            'branches'   => $this->activeBranchesForScope(branch_scope_id()),
        ];

        return view('products/create', $data);
    }

    /**
     * Validates and inserts a new product via ProductModel. Always starts
     * at quantity 0 (see ProductModel::createProduct()) - stock is
     * established afterwards through a Stock Movement, never set here. SKU
     * is never read from the request at all - it's generated server-side
     * from the new product's own id (see ProductModel::createProduct()), so
     * there's nothing here for a posted/hidden 'sku' field to influence.
     */
    protected function store(): RedirectResponse
    {
        $scope = branch_scope_id();

        $data = [
            'name'        => $this->request->getPost('name'),
            'category_id' => $this->request->getPost('category_id'),
            // Branch-scoped roles (Staff/Branch Manager) can never place a
            // product in another branch, regardless of what the submitted
            // form contains. A null scope (Admin has no products access at
            // all; only Inventory Manager reaches this in practice) means
            // the posted branch_id is used - validated server-side as an
            // existing, active branch in ProductModel::createProduct().
            'branch_id'   => $scope ?? $this->request->getPost('branch_id'),
            'price'       => $this->request->getPost('price'),
            'status'      => $this->request->getPost('status'),
        ];

        if ($this->productModel->createProduct($data) === false) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->productModel->errors());
        }

        return redirect()->to('/products')->with('success', 'Product created successfully.');
    }

    /**
     * Shows the edit form on GET, processes submission on POST. Returns a
     * 404 (not a 403) if the product belongs to a different branch than a
     * non-admin's own - it must look exactly like it doesn't exist, per
     * "must not be able to see or edit another branch's data, even by
     * guessing a URL/ID."
     */
    public function edit($id = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $product = $this->productModel->find($id);

        if ($product === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->guardBranchOwnership($product['branch_id']);

        // Same upfront redirect as create() (see there) - Cannot Edit
        // either, once the session's own branch is inactive.
        if (! branch_scope_is_active()) {
            return redirect()->to('/products')->with('error', 'Your branch is inactive. Product operations are disabled.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->update($id);
        }

        $data = [
            'activePage' => 'products',
            'title'      => 'Edit Product',
            'product'    => $product,
            'categories' => $this->categoryModel->findAll(),
            'branches'   => $this->activeBranchesForScope(branch_scope_id()),
        ];

        return view('products/edit', $data);
    }

    /**
     * Validates and updates an existing product via ProductModel. Quantity
     * is never accepted here (see ProductModel::updateProduct()) - stock
     * changes must go through Stock Movements, not this form. SKU is
     * likewise never read from the request - it's permanent from creation
     * and never regenerated or edited (see ProductModel::updateProduct()).
     */
    protected function update(int $id): RedirectResponse
    {
        $scope = branch_scope_id();

        $data = [
            // Required so the {id} placeholder in ProductModel's
            // is_unique[products.sku,id,{id}] rule can exclude this row.
            'id'          => $id,
            'name'        => $this->request->getPost('name'),
            'category_id' => $this->request->getPost('category_id'),
            // Branch-scoped roles can never move a product to another
            // branch. A null scope (only Inventory Manager reaches this in
            // practice) honors the posted branch_id, validated
            // server-side in ProductModel::updateProduct().
            'branch_id'   => $scope ?? $this->request->getPost('branch_id'),
            'price'       => $this->request->getPost('price'),
            'status'      => $this->request->getPost('status'),
        ];

        if (! $this->productModel->updateProduct($id, $data)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->productModel->errors());
        }

        return redirect()->to('/products')->with('success', 'Product updated successfully.');
    }

    /**
     * Deletes an existing product via ProductModel. Same branch-ownership
     * guard as edit() - a 404 if it's not this non-admin's own branch.
     */
    public function delete($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $product = $this->productModel->find($id);

        if ($product === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->guardBranchOwnership($product['branch_id']);

        $this->productModel->delete($id);

        return redirect()->to('/products')->with('success', 'Product deleted successfully.');
    }

    /**
     * Throws a 404 if $recordBranchId doesn't match the current session's
     * branch scope (Admin, whose scope is null, always passes).
     */
    private function guardBranchOwnership($recordBranchId): void
    {
        $scope = branch_scope_id();

        if ($scope !== null && (int) $recordBranchId !== $scope) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * The branch list for a dropdown: every branch for Admin (scope null),
     * or only the session's own branch for a scoped (non-admin) user - so
     * the UI never even offers another branch as a choice, on top of the
     * server-side enforcement in store()/update().
     */
    private function branchesForScope(?int $scope): array
    {
        return $scope === null
            ? $this->branchModel->findAll()
            : $this->branchModel->where('id', $scope)->findAll();
    }

    /**
     * Same as branchesForScope(), restricted to active branches only - used
     * for the Create/Edit branch selector so an inactive branch is never
     * even offered as a choice, on top of the server-side active-branch
     * enforcement in ProductModel::createProduct()/updateProduct().
     */
    private function activeBranchesForScope(?int $scope): array
    {
        $builder = $this->branchModel->where('status', 'active');

        return $scope === null
            ? $builder->findAll()
            : $builder->where('id', $scope)->findAll();
    }
}
