# Inventory Management System

A multi-branch inventory and order management system built with **CodeIgniter 4**. It manages products, categories, stock levels, and a full multi-step order approval/fulfillment workflow, with role- and branch-scoped access control for four distinct user roles.

## 1. Project Overview

The system supports an organization with multiple branches, each holding its own product catalog and stock. Staff at a branch raise stock requests ("orders") for products at their branch; a Branch Manager reviews and approves or rejects them; a central Inventory Manager packs approved orders; and the Branch Manager ships and confirms delivery. Stock levels are adjusted automatically at delivery time, and every manual stock adjustment is recorded as an auditable stock movement.

Core capabilities:

- Product catalog management with categories, pricing, and per-branch stock levels
- Manual stock adjustments (Stock In / Stock Out) with a full, immutable movement history
- Multi-product orders with an 8-stage approval and fulfillment workflow
- Role-based access control (RBAC) with four roles and branch-level data isolation
- Branch and user administration
- Dashboards tailored per role, plus filterable reports with CSV export
- Session-based authentication with CSRF protection on all state-changing requests

## 2. Technology Stack

| Layer | Technology |
|---|---|
| Framework | CodeIgniter 4 (PHP ^8.2) |
| Database | MySQL (MySQLi driver) |
| Frontend | Server-rendered PHP views, Bootstrap 5.3.3, Bootstrap Icons 1.11.3 (via CDN) |
| Auth | CodeIgniter native sessions + `password_hash()` / `password_verify()` |
| Architecture | MVC, with route-level filters, model-layer business logic, and shared procedural helpers |
| Dependency management | Composer |

## 3. System Architecture (MVC)

The application follows CodeIgniter's standard MVC structure, with two extra layers to keep authorization and workflow rules centralized:

```
Request → Routes → Filter (RoleAuth) → Controller → Model → Database
                                            ↓
                                          View (layout + partials)
```

- **Routes** (`app/Config/Routes.php`) map URLs to controller methods, each tagged with the resource it protects (e.g. `roleauth:products`).
- **Filters** (`app/Filters/RoleAuth.php`) run before every protected route: verify the session is authenticated, then check the role against the shared permission map.
- **Controllers** (`app/Controllers/`) handle HTTP input, enforce branch-scoping, and delegate persistence/business rules to models.
- **Models** (`app/Models/`) own validation, database access, and workflow logic (e.g. `OrderModel::transitionStatus()`, `StockMovementModel::createMovement()`).
- **Views** (`app/Views/`) are server-rendered PHP templates sharing a common layout (`layouts/layout.php`, `navbar.php`, `sidebar.php`, `footer.php`).
- **Helpers** (`app/Helpers/`) hold the cross-cutting rules referenced by both controllers and views, so authorization logic is never duplicated:
  - `auth_helper.php` — the role→resource permission map and branch-scoping rules
  - `order_workflow_helper.php` — the order status state machine and per-role transition rules
  - `filter_helper.php` — shared input/date validation helpers

Business rules are deliberately implemented in the Model layer rather than in Controllers — validation, workflow transitions (e.g. `OrderModel::transitionStatus()`), stock adjustments, and audit stamping all live in the relevant model. Controllers are kept lightweight: they read request input, enforce branch scope, call the appropriate model method, and render a view. This keeps MVC separation clean, avoids duplicating business logic across controllers, and gives the workflow and validation rules a single, testable home.

## 4. Roles & Permissions

Four roles are seeded by default (`RoleSeeder`):

| Role | Scope | Access |
|---|---|---|
| **Admin** | Global | Dashboard (monitoring only), global read-only Orders visibility, Users, Branches, Reports. No access to Products, Categories, or Stock Movements — administration only, not day-to-day inventory operations. |
| **Staff** | Own branch | Dashboard, Orders (create/edit/delete while an order is still *Pending*, submit for approval). No Products/Categories/Stock Movements/Users/Branches access. |
| **Branch Manager** | Own branch | Dashboard, Products, Orders (the sole approve/reject/cancel/ship/deliver role for their branch), Stock Movements, Reports. No Users/Branches access. |
| **Inventory Manager** | Global (all branches) | Dashboard, Products, Categories, Stock Movements, Orders (view + Pack action only), Reports — across every branch, not just one. No Users/Branches access. |

Permissions are defined once in `role_permissions()` (`app/Helpers/auth_helper.php`) and enforced by the `RoleAuth` filter on every route; the same map drives which links the sidebar shows, so there is a single source of truth for both enforcement and navigation.

Branch data isolation (`branch_scope_id()`) additionally restricts Staff and Branch Manager to only see/edit their own branch's products, orders, and stock movements, while Admin and Inventory Manager have cross-branch visibility (for supervision and centralized inventory operations, respectively).

## 5. Order Workflow

Orders move through a defined state machine, with each transition restricted to a specific role and validated server-side (never trusted from the client):

```
Pending → Awaiting Approval → Approved → Packed → Shipped → Delivered
   ↑              │
   └── Rejected ◄─┘

(Pending | Awaiting Approval | Approved | Packed) → Cancelled
```

| Transition | Allowed role | Notes |
|---|---|---|
| Create order (→ Pending) | Staff | Multi-product order; price is always resolved server-side from the product record |
| Pending → Awaiting Approval | Staff | Submits the order for review |
| Awaiting Approval → Approved / Rejected | Branch Manager | Rejection requires a reason. A user can never approve/reject their own order |
| Rejected → Pending | Staff | Reopens the order for correction and resubmission |
| Approved → Packed | Inventory Manager | Stock availability is re-checked for every line item before packing |
| Packed → Shipped | Branch Manager | |
| Shipped → Delivered | Branch Manager | Stock is deducted for every order item and a corresponding `stock_movements` (type `out`) row is recorded automatically |
| (Pending / Awaiting Approval / Approved / Packed) → Cancelled | Branch Manager | Requires a cancellation reason |

`Delivered` and `Cancelled` are terminal states. Every transition is validated against the current status (with race-condition protection via a conditional update) so a duplicate or concurrent action can never be applied twice. The full rule set lives in `order_workflow_helper.php` and is enforced centrally by `OrderModel::transitionStatus()`.

## 6. Database Overview

MySQL schema, managed entirely through CodeIgniter migrations (`app/Database/Migrations/`):

| Table | Purpose |
|---|---|
| `roles` | The four fixed roles (Admin, Staff, Branch Manager, Inventory Manager) |
| `branches` | Branch locations (`name`, `location`, `status`) |
| `users` | User accounts (`name`, `email`, `password_hash`, `role_id`, `branch_id`, `status`) |
| `categories` | Product categories (`name`, `description`, `status`) |
| `products` | Product catalog: `name`, `category_id`, `sku` (auto-generated as `PRD-000001`), `price`, `branch_id`, `quantity`, `status` |
| `orders` | Order header: `order_number` (auto-generated as `ORD-00001`), `branch_id`, `created_by`, `status`, `total`, plus one audit timestamp/actor pair per workflow stage (`submitted_*`, `approved_*`, `rejected_*` + reason, `packed_*`, `shipped_*`, `delivered_*`, `cancelled_*` + reason) |
| `order_items` | Order line items: `order_id`, `product_id`, `quantity`, `price` — the authoritative source of what's in an order (supports multi-product orders) |
| `stock_movements` | Immutable stock ledger: `product_id`, `type` (`in`/`out`), `quantity`, `note`, `created_by`, `created_at` |

Simplified relationship diagram:

```text
Branch
   │
   ├── Users
   ├── Products
   └── Orders
          │
          └── Order Items
                    │
                    └── Stock Movements
```

Key relationships: every `users`/`products`/`orders` row belongs to a `branches` row; `orders` belong to the creating `users` row and contain one or more `order_items`; `stock_movements` reference the affected `products` row and the acting `users` row. Stock movements are append-only — corrections are made by recording a new, reversing movement rather than editing history.

## 7. Local Setup

**Requirements:** PHP ^8.2 (with `intl` and `mbstring` extensions), Composer, MySQL.

1. **Install dependencies**
   ```bash
   composer install
   ```

2. **Configure the environment**

   Copy `env` to `.env` (or edit the existing `.env`) and set your database credentials:
   ```
   CI_ENVIRONMENT = development

   database.default.hostname = localhost
   database.default.database = ims_training
   database.default.username = root
   database.default.password =
   database.default.DBDriver = MySQLi
   database.default.port = 3306
   ```
   Create the database (e.g. `ims_training`) in MySQL beforehand.

3. **Run migrations**
   ```bash
   php spark migrate
   ```

4. **Seed the database**
   ```bash
   php spark db:seed DatabaseSeeder
   ```
   This seeds roles, a default category set, a default "Main Branch", and the initial admin account. All seeders are idempotent and safe to re-run.

5. **Serve the application**
   ```bash
   php spark serve
   ```
   The app will be available at `http://localhost:8080`.

## 8. Default Demo Accounts

The following demo accounts are available for logging in and exercising each role's workflow:

| Role | Email | Password |
|------|-------|----------|
| Admin | `admin@example.com` | `Admin@123` |
| Inventory Manager | `inventory@example.com` | `DevPass@123` |
| Branch Manager | `manager@example.com` | `DevPass@123` |
| Staff | `staff@example.com` | `DevPass@123` |

Additional branch-specific demo accounts may exist depending on the seeded database — check the **Users** section (Admin only) for the full list. New users for any role can also be created from there and assigned to a branch as needed.

> Change all default demo passwords before any real/shared deployment.

## 9. Security Features

- **Authentication** via hashed passwords (`password_hash` / `password_verify`, bcrypt/argon via PHP's default algorithm) and server-side sessions; session ID is regenerated on login.
- **CSRF protection** is enabled globally (`app/Config/Filters.php`) — every POST request across the app requires a valid CSRF token.
- **Role-based access control** enforced server-side on every route via the `RoleAuth` filter — not just hidden in the UI.
- **Branch-level data isolation**: Staff and Branch Manager can never view, edit, or act on another branch's products, orders, or stock movements, even by guessing a URL/ID — every controller re-validates ownership server-side.
- **No self-approval**: a user can never approve or reject an order they created themselves, enforced at the model layer regardless of role.
- **Server-side authoritative pricing and stock**: order prices are always resolved from the product record (never trusted from client input); stock sufficiency is re-validated at both Pack and Deliver time, with race-safe conditional status updates to prevent double-processing.
- **Immutable audit trail**: stock movements cannot be edited or deleted, and every order workflow stage stamps a timestamp and acting user.
- **Input validation** on every model (`$validationRules`) covering required fields, types, uniqueness, and value ranges (e.g. non-negative stock/price).

## 10. Project Structure

```
app/
├── Commands/           Custom Spark CLI commands
├── Config/              Framework & app configuration (Routes, Filters, Database, App, ...)
├── Controllers/          Request handling per module (Auth, Dashboard, Product, Category,
│                         Order, StockMovement, User, Branch, Reports, Profile)
├── Database/
│   ├── Migrations/       Schema definitions, applied in order via `php spark migrate`
│   └── Seeds/            RoleSeeder, CategorySeeder, AdminUserSeeder, DatabaseSeeder
├── Filters/              RoleAuth.php — authentication + role-based route protection
├── Helpers/              auth_helper, order_workflow_helper, filter_helper
├── Language/             Localization strings
├── Models/               ProductModel, OrderModel, OrderItemModel, StockMovementModel,
│                         UserModel, RoleModel, BranchModel, CategoryModel, ReportsModel
└── Views/
    ├── auth/              Login
    ├── branches/           Branch CRUD
    ├── categories/         Category CRUD
    ├── dashboard/          Role-specific dashboards
    ├── layouts/            Shared layout, navbar, sidebar, footer
    ├── orders/              Order list/create/edit
    ├── products/            Product CRUD
    ├── profile/             Self-service profile & password change
    ├── reports/             Filterable reports + CSV export
    ├── stock_movements/     Stock movement list/create
    └── users/                User CRUD (Admin only)
public/                   Web root (index.php entry point)
writable/                 Logs, cache, session files, uploads
```

## 11. Key Features

- **Multi-product orders** — a single order can contain multiple product lines, each independently priced and stock-checked.
- **Auto-generated identifiers** — product SKUs (`PRD-000001`) and order numbers (`ORD-00001`) are derived server-side from the record's own ID, never user-entered, so they can never collide.
- **Full order lifecycle tracking** — every stage (submitted, approved, rejected, packed, shipped, delivered, cancelled) records both a timestamp and the acting user.
- **Automatic stock deduction on delivery** — delivering an order deducts stock for every line item and writes a matching `stock_movements` record, with all-or-nothing validation (an order is never partially delivered).
- **Role-tailored dashboards** — Admin sees system-wide monitoring KPIs, Inventory Manager sees cross-branch inventory KPIs with a branch filter, and Branch Manager/Staff see their own branch's activity and (for Branch Manager) an approval queue.
- **Reports with export** — low-stock, out-of-stock, order-status, and stock-movement summaries, filterable by date range, branch, product, and status, with CSV export for low-stock and order reports.
- **Branch and category management** with active/inactive status, feeding validation elsewhere (e.g. products can only be assigned to an active branch).
- **Self-service profile** — every authenticated user can update their own profile and change their password (with current-password verification).


## Branch Test

This change was made from the feature/branch-management branch.