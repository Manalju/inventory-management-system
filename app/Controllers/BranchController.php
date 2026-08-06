<?php

namespace App\Controllers;

use App\Models\BranchModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class BranchController extends BaseController
{
    protected BranchModel $branchModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->branchModel = new BranchModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $data = [
            'activePage' => 'branches',
            'title'      => 'Branches',
            'branches'   => $this->branchModel->orderBy('id', 'DESC')->findAll(),
        ];

        return view('branches/index', $data);
    }

    /**
     * Shows the create form on GET, processes submission on POST.
     */
    public function create()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->store();
        }

        $data = [
            'activePage' => 'branches',
            'title'      => 'Create Branch',
        ];

        return view('branches/create', $data);
    }

    /**
     * Validates and inserts a new branch via BranchModel.
     */
    protected function store(): RedirectResponse
    {
        $data = [
            'name'     => $this->request->getPost('name'),
            'location' => $this->request->getPost('location'),
            'status'   => $this->request->getPost('status'),
        ];

        if (! $this->branchModel->insert($data)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->branchModel->errors());
        }

        return redirect()->to('/branches')->with('success', 'Branch created successfully.');
    }

    /**
     * Shows the edit form on GET, processes submission on POST.
     */
    public function edit($id = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $branch = $this->branchModel->find($id);

        if ($branch === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->update($id);
        }

        $data = [
            'activePage' => 'branches',
            'title'      => 'Edit Branch',
            'branch'     => $branch,
        ];

        return view('branches/edit', $data);
    }

    /**
     * Validates and updates an existing branch via BranchModel.
     */
    protected function update(int $id): RedirectResponse
    {
        $data = [
            // Required so the {id} placeholder in BranchModel's
            // is_unique[branches.name,id,{id}] rule can exclude this row.
            'id'       => $id,
            'name'     => $this->request->getPost('name'),
            'location' => $this->request->getPost('location'),
            'status'   => $this->request->getPost('status'),
        ];

        if (! $this->branchModel->update($id, $data)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->branchModel->errors());
        }

        return redirect()->to('/branches')->with('success', 'Branch updated successfully.');
    }

    /**
     * Permanently deletes a branch and every row that depends on it
     * (users, products, orders, order_items, stock movements) - see
     * BranchModel::deleteBranch() for the exact transactional deletion
     * order. Irreversible, and no longer conditional on whether the
     * branch has history - the old "referenced -> blocked, offer
     * Deactivate instead" fallback has been removed entirely (see
     * deactivate() below, which remains available as its own,
     * independent action). POST-only (see Routes.php) and restricted to
     * Admin via the roleauth:branches filter + role_permissions()
     * ('branches' => [1]) - the same single source of truth already
     * enforcing every other branches/* route, not duplicated here.
     */
    public function delete($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $branch = $this->branchModel->find($id);

        if ($branch === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->branchModel->deleteBranch((int) $id)) {
            return redirect()->to('/branches')->with('error', 'Unable to delete this branch. Please try again.');
        }

        return redirect()->to('/branches')->with('success', 'Branch and all related data were permanently deleted.');
    }

    /**
     * Takes a branch offline (status -> inactive) without deleting
     * anything - a fully independent action from delete() above, not a
     * fallback triggered by it. Only ever changes this branch's own
     * status column; every dependent user/product/order/stock-movement
     * row is left completely untouched, so no data restoration is ever
     * needed if the branch is later reactivated via the normal Edit form
     * (status back to Active) - every other part of the Branch Lifecycle
     * Policy reads status live, not a point-in-time snapshot.
     */
    public function deactivate($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $branch = $this->branchModel->find($id);

        if ($branch === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->branchModel->deactivate((int) $id);

        return redirect()->to('/branches')->with(
            'success',
            "The branch has been deactivated successfully.\nHistorical data has been preserved."
        );
    }
}
