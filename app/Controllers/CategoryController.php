<?php

namespace App\Controllers;

use App\Models\CategoryModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class CategoryController extends BaseController
{
    protected CategoryModel $categoryModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        $this->categoryModel = new CategoryModel();
    }

    public function index()
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $filters = [
            'search' => $this->request->getGet('search'),
            'status' => $this->request->getGet('status'),
        ];

        $data = [
            'activePage' => 'categories',
            'title'      => 'Categories',
            'categories' => $this->categoryModel->getAllOrdered($filters),
            'filters'    => $filters,
        ];

        return view('categories/index', $data);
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
            'activePage' => 'categories',
            'title'      => 'Create Category',
        ];

        return view('categories/create', $data);
    }

    /**
     * Validates and inserts a new category via CategoryModel. Defaults to
     * Active if no status was posted (matches the column's own DB default,
     * kept explicit here since the Create form always submits one).
     */
    protected function store(): RedirectResponse
    {
        $data = [
            // Trimmed before validation/storage - a name of only whitespace
            // must be rejected (required's own trim-check already handles
            // that), and a name padded with stray leading/trailing spaces
            // must never be stored as if it were meaningfully different
            // from its trimmed form.
            'name'        => trim((string) $this->request->getPost('name')),
            'description' => $this->request->getPost('description'),
            'status'      => $this->request->getPost('status') ?: 'active',
        ];

        if (! $this->categoryModel->insert($data)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->categoryModel->errors());
        }

        return redirect()->to('/categories')->with('success', 'Category created successfully.');
    }

    /**
     * Shows the edit form on GET, processes submission on POST.
     */
    public function edit($id = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $category = $this->categoryModel->find($id);

        if ($category === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->update($id);
        }

        $data = [
            'activePage' => 'categories',
            'title'      => 'Edit Category',
            'category'   => $category,
        ];

        return view('categories/edit', $data);
    }

    /**
     * Validates and updates an existing category via CategoryModel.
     */
    protected function update(int $id): RedirectResponse
    {
        $data = [
            // Required so the {id} placeholder in CategoryModel's
            // is_unique[categories.name,id,{id}] rule can exclude this row.
            'id'          => $id,
            'name'        => trim((string) $this->request->getPost('name')),
            'description' => $this->request->getPost('description'),
            'status'      => $this->request->getPost('status') ?: 'active',
        ];

        if (! $this->categoryModel->update($id, $data)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->categoryModel->errors());
        }

        return redirect()->to('/categories')->with('success', 'Category updated successfully.');
    }

    /**
     * Deletes an existing category via CategoryModel, refusing if it's
     * still referenced by any product.
     */
    public function delete($id = null): RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        $category = $this->categoryModel->find($id);

        if ($category === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->categoryModel->deleteCategory((int) $id)) {
            return redirect()->to('/categories')->with('error', 'This category cannot be deleted because it is assigned to one or more products.');
        }

        return redirect()->to('/categories')->with('success', 'Category deleted successfully.');
    }
}
