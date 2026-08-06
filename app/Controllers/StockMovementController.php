<?php

namespace App\Controllers;

use App\Models\BranchModel;
use App\Models\ProductModel;
use App\Models\StockMovementModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class StockMovementController extends BaseController
{
    protected StockMovementModel $stockMovementModel;
    protected ProductModel $productModel;
    protected BranchModel $branchModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->stockMovementModel = new StockMovementModel();
        $this->productModel       = new ProductModel();
        $this->branchModel        = new BranchModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $scope = branch_scope_id();

        $filters = [
            'search'    => $this->request->getGet('search'),
            'type'      => $this->request->getGet('type'),
            // Non-admins are locked to their own branch regardless of the
            // query string; only a globally-scoped session's own filter
            // choice is honored.
            'branch_id' => $scope ?? $this->request->getGet('branch_id'),
            'date_from' => $this->request->getGet('date_from'),
            'date_to'   => $this->request->getGet('date_to'),
        ];

        $data = [
            'activePage' => 'stock_movements',
            'title'      => 'Stock Movements',
            'movements'  => $this->stockMovementModel->getAllWithDetails($filters),
            'branches'   => $scope === null ? $this->branchModel->findAll() : $this->branchModel->where('id', $scope)->findAll(),
            'filters'    => $filters,
        ];

        return view('stock_movements/index', $data);
    }

    /**
     * Shows the create form on GET, processes submission on POST. For a
     * globally-scoped session (Inventory Manager - the only role that
     * reaches this with a null scope), the Branch must be chosen first: no
     * ?branch_id= yet means show only the branch-selection step, so the
     * Product dropdown that follows it is never populated across every
     * branch's products at once. A branch-scoped session (Staff/Branch
     * Manager) skips straight to the product form, exactly as before -
     * their branch is never in question.
     */
    public function create()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        // Branch Lifecycle Policy (INACTIVE BRANCH POLICY - Stock: Cannot
        // create Stock Movements): only applies to a branch-scoped session
        // (Branch Manager) - always true for a global scope (Inventory
        // Manager), whose explicit branch-picker step already only offers
        // active branches (see activeBranchIdFromGet()). Checked before the
        // POST dispatch too, so this also covers store()'s branch-scoped
        // fast path - the actual non-bypassable enforcement is
        // StockMovementModel::createMovement(), which store() always goes
        // through regardless of this check.
        if (! branch_scope_is_active()) {
            return redirect()->to('/stock-movements')->with('error', 'Your branch is inactive. Stock movements cannot be created.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->store();
        }

        $scope = branch_scope_id();

        if ($scope === null) {
            $branchId = $this->activeBranchIdFromGet();

            if ($branchId === null) {
                return view('stock_movements/create', [
                    'activePage'    => 'stock_movements',
                    'title'         => 'Create Stock Movement',
                    'chooseBranch'  => true,
                    'branches'      => $this->branchModel->where('status', 'active')->findAll(),
                ]);
            }

            $data = [
                'activePage'   => 'stock_movements',
                'title'        => 'Create Stock Movement',
                'chooseBranch' => false,
                'branchId'     => $branchId,
                'branchName'   => $this->branchModel->find($branchId)['name'] ?? '',
                'products'     => $this->productsForScope($branchId),
            ];

            return view('stock_movements/create', $data);
        }

        $data = [
            'activePage'   => 'stock_movements',
            'title'        => 'Create Stock Movement',
            'chooseBranch' => false,
            'branchId'     => $scope,
            'branchName'   => null,
            'products'     => $this->productsForScope($scope),
        ];

        return view('stock_movements/create', $data);
    }

    /**
     * Validates and creates a movement via StockMovementModel, which also
     * applies the resulting quantity change to the product. Rejects (404)
     * a product_id that doesn't belong to the effective branch (session
     * scope for Staff/Branch Manager, or the explicitly submitted
     * branch_id for a globally-scoped Inventory Manager) - never trusts
     * the dependent Product dropdown alone.
     */
    protected function store(): RedirectResponse
    {
        $productId = $this->request->getPost('product_id');
        $branchId  = $this->request->getPost('branch_id');

        $this->guardProductWithinScope($productId, $branchId);

        $data = [
            'product_id' => $productId,
            'type'       => $this->request->getPost('type'),
            'quantity'   => $this->request->getPost('quantity'),
            'note'       => $this->request->getPost('note'),
            'created_by' => session()->get('user_id'),
        ];

        if ($this->stockMovementModel->createMovement($data) === false) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->stockMovementModel->errors());
        }

        return redirect()->to('/stock-movements')->with('success', 'Stock movement created successfully.');
    }

    /**
     * Throws a 404 if $productId doesn't exist, or doesn't belong to the
     * effective branch: the session's own branch for a scoped user
     * (Staff/Branch Manager), or the explicitly submitted $branchId for a
     * globally-scoped one (Inventory Manager) - the dependent Product
     * dropdown is never trusted on its own, the actual product row is
     * always re-checked server-side.
     */
    private function guardProductWithinScope($productId, $branchId = null): void
    {
        $product = $this->productModel->find($productId);

        if ($product === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $scope = branch_scope_id();

        $expectedBranchId = $scope ?? (($branchId !== null && $branchId !== '') ? (int) $branchId : null);

        if ($expectedBranchId === null || (int) $product['branch_id'] !== $expectedBranchId) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * The product list for a dropdown: only products belonging to
     * $branchId.
     */
    private function productsForScope(?int $branchId): array
    {
        if ($branchId === null) {
            return [];
        }

        return $this->productModel->where('branch_id', $branchId)->findAll();
    }

    /**
     * The GET ?branch_id= value, validated as an existing, active branch -
     * an invalid/inactive/missing value is treated as "no branch chosen
     * yet" (back to the branch-selection step) rather than silently
     * showing an empty or wrong product list.
     */
    private function activeBranchIdFromGet(): ?int
    {
        $requested = $this->request->getGet('branch_id');

        if ($requested === null || $requested === '') {
            return null;
        }

        $branch = $this->branchModel->find((int) $requested);

        return ($branch !== null && $branch['status'] === 'active') ? (int) $branch['id'] : null;
    }
}
