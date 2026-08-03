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
     * Deletes a branch via BranchModel, refusing if it's still referenced
     * by any users, products, orders, or stock movements.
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
            return redirect()->to('/branches')->with('error', 'Cannot delete branch because it is being used.');
        }

        return redirect()->to('/branches')->with('success', 'Branch deleted successfully.');
    }
}
