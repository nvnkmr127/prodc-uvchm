# Module 08: Finance Reports, Expenses, Assets & Audits — Functional Specification

**System:** UVCHM College ERP (Laravel 11, PHP 8.2+)
**Module Scope:** Expense Categories, Expense Logging, Financial Reporting (Summary / Collections / Defaulters), Accountant Dashboard, Asset Categories, Asset Inventory & Bulk Import, Asset Reporting, Physical Audits, and Staff API v1 counterparts.
**Primary Code Paths:**
- Web Routes: [`routes/web.php`](file:///Users/naveenadicharla/Documents/test/prodc-uvchm/routes/web.php)
- API Routes: [`routes/api_v1_staff.php`](file:///Users/naveenadicharla/Documents/test/prodc-uvchm/routes/api_v1_staff.php)
- Web Controllers: `app/Http/Controllers/Admin/{ExpenseCategoryController,ExpenseController,FinancialReportController,AssetCategoryController,AssetController,AssetReportController,AuditController}.php`, `app/Http/Controllers/Accountant/DashboardController.php`
- API Controllers: `app/Http/Controllers/Api/V1/Finance/StaffFinanceAssetsController.php`, `app/Http/Controllers/Api/V1/System/StaffSystemAdminController.php`
- Service: `app/Services/ComponentFinancialReportService.php`
- Imports/Exports: `app/Imports/AssetsImport.php`, `app/Exports/{SampleAssetsExport,FinancialReportExport}.php`
- Console Command: `app/Console/Commands/CheckFinancialHealth.php`
- Models: `app/Models/{ExpenseCategory,Expense,AssetCategory,Asset,Audit,AuditItem}.php`

---

## 1. Module Overview

Module 08 covers non-tuition institutional financial operations and physical inventory control across four functional pillars:

1. **Expense Tracking** — Categorizing and logging institutional operating expenses (`expense_categories`, `expenses`).
2. **Financial Reporting & Accountant Analytics** — Generating date-bounded P&L summaries (payments collected vs. expenses logged), component-based fee collection reports, and component-based fee defaulter reports; plus an Accountant Dashboard controller (`Accountant\DashboardController`) designed for component-fee analytics.
3. **Asset Inventory Management** — Categorizing, tracking, bulk importing (Excel/CSV), bulk deleting, and filtering physical college assets (`asset_categories`, `assets`).
4. **Physical Asset Audits** — Creating audit sessions and tracking per-asset verification status (`audits`, `audit_items`).

All six Eloquent models in this module use the `App\Traits\WebhookEnabled` trait, automatically firing `EloquentWebhookEvent` on `created`, `updated`, and `deleted` events (with recursion guard depth capped at 3).

---

## 2. Features & Sub-Features

### 2.1 Expense Categories
- List expense categories (newest first on web; alphabetical on API/lookups).
- Create expense category with unique name.
- Edit / update expense category name (unique ignoring self).
- Delete expense category (cascades to child `expenses` rows in DB).
- Staff API read endpoints + lookup endpoint (`expense_categories`).

### 2.2 Expense Logging
- List expenses with eager-loaded category (`Expense::with('category')`).
- Create expense entry linked to an expense category.
- Edit / update expense entry.
- Delete expense entry.
- Staff API endpoints for listing (paginated), viewing, creating, updating, and deleting.

### 2.3 Financial Reporting
- **Income & Expense Summary (`summary`)**: Total payments (`Payment::sum('amount')`), total expenses (`Expense::sum('amount')`), net profit/loss (`income - expenses`), and expense breakdown by category for pie chart rendering; PDF download via DomPDF (`summary_pdf`).
- **Fee Collection Report (`collections`)**: Component-based payment report delegated to `ComponentFinancialReportService::generateCollectionReport()`, with analytics (daily trend, payment method breakdown, component breakdown, peak day) and Excel download option.
- **Fee Defaulter Report (`defaulters`)**: Component-based outstanding/overdue student fee report delegated to `ComponentFinancialReportService::generateDefaulterReport()`, with severity/risk scoring and Excel download option.
- **Date Range Presets**: `today`, `yesterday`, `this_week`, `last_week`, `last_7_days`, `last_30_days`, `this_month`, `last_month`, `this_year`, `last_year`, and `custom` (`start_date`/`end_date`).
- **Print Support**: Client-side `window.print()` with `.no-print` and `.printable` CSS classes.
- **Staff API Financial Report**: Minimal date-range expense total endpoint (`GET /api/v1/staff/reports/financial`).
- **CLI Health Check**: `php artisan finance:health-check` (`CheckFinancialHealth`).

### 2.4 Accountant Dashboard *(Implemented controller, unrouted)*
- `App\Http\Controllers\Accountant\DashboardController` aggregates component-based financial overview, collection summary, defaulter severity analysis, recent 30-day transactions (top 15), 12-month trends & forecasting, component category breakdown, batch performance ranking, and collection efficiency score.

### 2.5 Asset Categories
- List asset categories (newest first on web; alphabetical on API/lookups).
- Create asset category with unique name.
- Update asset category name (unique ignoring self).
- Delete asset category (cascades to child `assets` rows in DB).
- Staff API read endpoints + lookup endpoint (`asset_categories`).

### 2.6 Asset Inventory
- List assets with category (`Asset::with('category')`) and categories dropdown.
- Create / view / edit / update / delete individual asset.
- Bulk delete selected assets via AJAX JSON endpoint (`POST /admin/assets/bulk-destroy`).
- Bulk import assets via Excel/CSV (`POST /admin/assets/import` using `AssetsImport`).
- Download sample Excel template (`GET /admin/assets/import/sample` using `SampleAssetsExport`).
- Staff API endpoints for CRUD, bulk delete, import, and sample download.

### 2.7 Asset Reports
- Filterable asset listing by `category_id` and `condition` (`GET /admin/reports/assets`).
- Staff API endpoint (`GET /api/v1/staff/reports/assets`).

### 2.8 Physical Audits
- List audit sessions with auditor user (`Audit::with('user')`).
- Start a new audit session (`POST /admin/audits`), defaulting to `status = 'In Progress'`, `audit_date = Carbon::now()`, `audited_by_user_id = Auth::id()`.
- View audit session checklist (`GET /admin/audits/{audit}`), filterable by `category_id` and `location` (substring `LIKE`).
- *(Incomplete)* Recording individual `audit_items` statuses (`Found`, `Damaged`, `Missing`) and finalizing (`Completed`) the audit are referenced in Blade view [`admin/audits/show.blade.php`](file:///Users/naveenadicharla/Documents/test/prodc-uvchm/resources/views/admin/audits/show.blade.php) but have no controller methods or routes.

---

## 3. Functional Logic

### 3.1 Web Routes (`routes/web.php`)

| Route Pattern | Name | Controller Method | Middleware |
|---|---|---|---|
| `Resource admin/expense-categories` | `admin.expense-categories.*` | `ExpenseCategoryController` (index, create, store, edit, update, destroy) | `permission:manage financials` |
| `Resource admin/expenses` | `admin.expenses.*` | `ExpenseController` (index, create, store, edit, update, destroy) | `permission:manage financials` |
| `Resource admin/asset-categories` | `admin.asset-categories.*` | `AssetCategoryController` (index, create, store, edit, update, destroy) | `permission:manage inventory` |
| `Resource admin/assets` | `admin.assets.*` | `AssetController` (index, create, store, show, edit, update, destroy) | `permission:manage inventory` |
| `POST admin/assets/import` | `admin.assets.import.store` | `AssetController@import` | `permission:manage inventory` |
| `GET admin/assets/import/sample` | `admin.assets.import.sample` | `AssetController@downloadSample` | `permission:manage inventory` |
| `POST admin/assets/bulk-destroy` | `admin.assets.bulkDestroy` | `AssetController@bulkDestroy` | `permission:manage inventory` |
| `Resource admin/audits` (only `index`, `store`, `show`) | `admin.audits.*` | `AuditController@{index,store,show}` | `permission:manage inventory` |
| `GET admin/reports/financial` | `admin.reports.financial.show` | `FinancialReportController@show` | `permission:manage reports` |
| `GET admin/reports/assets` | `admin.reports.assets.index` | `AssetReportController@index` | `permission:manage reports` |

> **Note:** `App\Http\Controllers\Accountant\DashboardController` has **no route registered** in `routes/web.php`. `admin.audits.complete` and `admin.audits.items.store` are referenced in `resources/views/admin/audits/show.blade.php` but **do not exist** in `routes/web.php`.

### 3.2 Staff API v1 Routes (`routes/api_v1_staff.php`)

All routes are prefixed with `/api/v1/staff/` (inheriting `auth:sanctum` and `abilities:staff` group middleware) plus the Spatie permission shown:

| HTTP & Path | Name | Controller Method | Middleware | Response Behavior |
|---|---|---|---|---|
| `GET /expense-categories` | `expense-categories.index` | `StaffFinanceAssetsController@expenseCategories` | `permission:manage financials` | JSON `ApiResponse::ok` |
| `POST /expense-categories` | `expense-categories.store` | `StaffFinanceAssetsController@storeExpenseCategory` | `permission:manage financials` | Delegates to `ExpenseCategoryController@store` (**returns Redirect**) |
| `GET /expense-categories/{expense_category}` | `expense-categories.show` | `StaffFinanceAssetsController@showExpenseCategory` | `permission:manage financials` | JSON `ApiResponse::ok` |
| `PUT/PATCH /expense-categories/{expense_category}` | `expense-categories.update` | `StaffFinanceAssetsController@updateExpenseCategory` | `permission:manage financials` | Delegates to `ExpenseCategoryController@update` (**returns Redirect**) |
| `DELETE /expense-categories/{expense_category}` | `expense-categories.destroy` | `StaffFinanceAssetsController@destroyExpenseCategory` | `permission:manage financials` | Delegates to `ExpenseCategoryController@destroy` (**returns Redirect**) |
| `GET /expenses` | `expenses.index` | `StaffFinanceAssetsController@expenses` | `permission:manage financials` | JSON paginated (`ApiResponse::ok`, max 50/page) |
| `POST /expenses` | `expenses.store` | `StaffFinanceAssetsController@storeExpense` | `permission:manage financials` | Delegates to `ExpenseController@store` (**returns Redirect**) |
| `GET /expenses/{expense}` | `expenses.show` | `StaffFinanceAssetsController@showExpense` | `permission:manage financials` | JSON `ApiResponse::ok` |
| `PUT/PATCH /expenses/{expense}` | `expenses.update` | `StaffFinanceAssetsController@updateExpense` | `permission:manage financials` | Delegates to `ExpenseController@update` (**returns Redirect**) |
| `DELETE /expenses/{expense}` | `expenses.destroy` | `StaffFinanceAssetsController@destroyExpense` | `permission:manage financials` | Delegates to `ExpenseController@destroy` (**returns Redirect**) |
| `GET /asset-categories` | `asset-categories.index` | `StaffFinanceAssetsController@assetCategories` | `permission:manage inventory` | JSON `ApiResponse::ok` |
| `POST /asset-categories` | `asset-categories.store` | `StaffFinanceAssetsController@storeAssetCategory` | `permission:manage inventory` | Delegates to `AssetCategoryController@store` (**returns Redirect**) |
| `GET /asset-categories/{asset_category}` | `asset-categories.show` | `StaffFinanceAssetsController@showAssetCategory` | `permission:manage inventory` | JSON `ApiResponse::ok` |
| `PUT/PATCH /asset-categories/{asset_category}` | `asset-categories.update` | `StaffFinanceAssetsController@updateAssetCategory` | `permission:manage inventory` | Delegates to `AssetCategoryController@update` (**returns Redirect**) |
| `DELETE /asset-categories/{asset_category}` | `asset-categories.destroy` | `StaffFinanceAssetsController@destroyAssetCategory` | `permission:manage inventory` | Delegates to `AssetCategoryController@destroy` (**returns Redirect**) |
| `GET /assets` | `assets.index` | `StaffFinanceAssetsController@assets` | `permission:manage inventory` | JSON paginated (`ApiResponse::ok`, with `category:id,name`, max 50/page) |
| `POST /assets` | `assets.store` | `StaffFinanceAssetsController@storeAsset` | `permission:manage inventory` | Delegates to `AssetController@store` (**returns Redirect**) |
| `POST /assets/bulk-destroy` | `assets.bulk-destroy` | `StaffFinanceAssetsController@bulkDestroyAssets` | `permission:manage inventory` | Delegates to `AssetController@bulkDestroy` (raw `JsonResponse`, not `ApiResponse` envelope) |
| `POST /assets/import` | `assets.import` | `StaffFinanceAssetsController@importAssets` | `permission:manage inventory` | Delegates to `AssetController@import` (**returns Redirect**) |
| `GET /assets/import/sample` | `assets.import.sample` | `StaffFinanceAssetsController@downloadAssetSample` | `permission:manage inventory` | Excel binary download |
| `GET /assets/{asset}` | `assets.show` | `StaffFinanceAssetsController@showAsset` | `permission:manage inventory` | JSON `ApiResponse::ok` with `category:id,name` |
| `PUT/PATCH /assets/{asset}` | `assets.update` | `StaffFinanceAssetsController@updateAsset` | `permission:manage inventory` | Delegates to `AssetController@update` (**returns Redirect**) |
| `DELETE /assets/{asset}` | `assets.destroy` | `StaffFinanceAssetsController@destroyAsset` | `permission:manage inventory` | Delegates to `AssetController@destroy` (**returns Redirect**) |
| `GET /audits` | `audits.index` | `StaffSystemAdminController@audits` | `permission:manage inventory` | JSON `ApiResponse::ok` (latest 50) |
| `POST /audits` | `audits.store` | `StaffSystemAdminController@storeAudit` | `permission:manage inventory` | Delegates to `AuditController@store` (**returns Redirect**) |
| `GET /audits/{audit}` | `audits.show` | `StaffSystemAdminController@showAudit` | `permission:manage inventory` | JSON `ApiResponse::ok` |
| `GET /reports/assets` | `reports.assets` | `StaffFinanceAssetsController@assetsReport` | `permission:manage reports` | Delegates to `AssetReportController@index` (**returns Blade view**) |
| `GET /reports/financial` | `reports.financial` | `StaffFinanceAssetsController@financialReport` | `permission:manage reports` | JSON `ApiResponse::ok` (`from`, `to`, `expenses_total` only; ignores injected `$reportService`) |

### 3.3 Service Methods (`ComponentFinancialReportService`)
- `generateDefaulterReport(array $filters = []): array` — Queries `Student` records with `studentFees` in `['unpaid', 'partial']` where `amount - concession_amount - paid_amount > 0`. Groups unpaid fees per `fee_category_id`, computes `total_outstanding`, `days_overdue`, `last_payment_date`, `last_payment_amount`, `severity_level`, `risk_category`, sorts descending by `total_outstanding`. Returns `['defaulters', 'summary', 'filters_applied']`.
- `generateCollectionReport(Carbon $startDate, Carbon $endDate, array $filters = []): array` — Queries `Payment` where `payment_type = 'component'` and `payment_date` between `$startDate` and `$endDate`, eager-loading `student.batch.course` and `componentItems.studentFee.feeCategory`. Computes `analytics` (total amount, payment count, unique students, average payment, daily collections, payment methods with %, component collections with %, peak collection day). Returns `['payments', 'analytics', 'period', 'filters_applied']`.
- Private helpers: `calculateDefaulterSummary()`, `generateCollectionAnalytics()`, `calculateSeverityLevel()`, `calculateRiskCategory()`.

---

## 4. Business Logic

### 4.1 Expense Categorization & Approval
- **Categorization**: Flat single-level taxonomy (`expense_categories.name`, unique). Every `Expense` requires a valid `expense_category_id`.
- **Approval Workflow**: **None exists.** Expenses are immediately created and included in financial summary totals without a status, approver, or pending/approved workflow.
- **Mass-assignment & Field Handling**:
  - `Expense::$fillable`: `['expense_category_id', 'description', 'amount', 'expense_date', 'vendor']`.
  - Both `ExpenseController@store` and `ExpenseController@update` run **two consecutive `$request->validate()` calls**. The first validates `vendor`, `min:0`, `max:255`. The second overwrites `$validated` with `receipt_number` (column does **not** exist in DB or `$fillable`), `min:0.01|max:9999999.99`, `max:500`, `before_or_equal:today`. Because `vendor` is omitted from the second `$validated`, **`vendor` is silently dropped** on every create/update, while `receipt_number` is silently discarded by mass assignment.

### 4.2 Financial P&L / Summary Calculations
In `FinancialReportController@generateSummaryReport(Carbon $startDate, Carbon $endDate)`:
- `total_income = Payment::whereBetween('payment_date', [$startDate, $endDate])->sum('amount')` *(includes all payment types, unlike `generateCollectionReport` which filters `payment_type = 'component'`).*
- `total_expenses = Expense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount')`.
- `net_profit = $totalIncome - $totalExpenses`.
- `expensesByCategory`: Inner join of `expenses` and `expense_categories` grouped by `expense_categories.name`, summed on `expenses.amount`.
- **Note**: There is no timezone override in `FinancialReportController` (uses app default Carbon timezone), whereas `StaffFinanceAssetsController@financialReport` explicitly uses `Asia/Kolkata`.

### 4.3 Defaulter Severity & Risk Scoring (`ComponentFinancialReportService`)
**Severity Level** (`calculateSeverityLevel($amount, $daysOverdue)`):
- `critical`: `daysOverdue >= 90` OR `amount >= 50000`
- `high`: `daysOverdue >= 60` OR `amount >= 25000`
- `medium`: `daysOverdue >= 30` OR `amount >= 10000`
- `low`: otherwise

**Risk Category** (`calculateRiskCategory($amount, $daysOverdue, $componentsCount)`):
- Amount score: `>= 50000` (+3), `>= 25000` (+2), `>= 10000` (+1)
- Overdue score: `>= 90` days (+3), `>= 60` days (+2), `>= 30` days (+1)
- Multiple components: `componentsCount >= 3` (+1)
- Classification: score `>= 5` → `high_risk`, `>= 3` → `medium_risk`, else `low_risk`.

*(Discrepancy)* `Accountant\DashboardController@getDefaulterAnalysis()` uses **different** severity thresholds (`critical`: `>60` days or `>25000`; `high`: `31-60` days or `15001-25000`; `medium`: `8-30` days or `5001-15000`; `low`: `<=7` days and `<=5000`).

### 4.4 Accountant Dashboard Metrics
- **Efficiency Score**: `max(0, min(100, (collection_rate * 0.7) - (overdue_rate * 0.3)))`.
- **Annual Target**: Hardcoded `10,000,000` (₹1 crore) in `getTargetVsActual()`; separate unused `getAnnualRevenueTarget()` assumes `active_students * 50,000`.
- **Monthly Target**: Base `500,000`, multiplied by `1.3` in admission months (`April–July`).
- **Batch Rating**: `score = collection_percentage - (overdue_rate * 0.5)`: `>=90` Excellent, `>=80` Good, `>=70` Average, `>=60` Below Average, `<60` Poor.
- **Stubbed/Hardcoded Methods**: `getCategoryCollectionRate()` always returns `85.5`; `identifySeasonalPatterns()` returns hardcoded arrays; `calculateRevenueGrowth()`, `calculateGrowthConsistency()`, `getYearOverYearComparison()`, `getCategoryTrends()`, `identifyImprovementAreas()`, `getBenchmarkComparison()`, `calculateRevenueVsTarget()` return `[]`; `getMonthlyAchievement()` returns `0`.

### 4.5 Asset Lifecycle, Depreciation & Assignment
- **Lifecycle/Conditions (DB enum)**: `'Good'`, `'Fair'`, `'Needs Repair'`, `'Damaged'`, `'Missing'` (default `'Good'`).
- **Depreciation**: **Not implemented.** No depreciation rate, useful life, salvage value, or current value calculation exists.
- **User/Department Assignment**: **Not implemented.** Assets store only a free-text `location` string (`text`) and integer `quantity` (default `1`). No `assigned_to_user_id` or assignment history table exists.
- **Double-Validation Bug in `AssetController`**:
  - `store()` validates `asset_code`, `quantity`, and title-case `condition` (`Good,Fair,Needs Repair,Damaged,Missing`) first, then runs a **second** validation requiring `asset_tag` (does not exist in DB/fillable), `purchase_date` (`before_or_equal:today`), `purchase_price`, and **lowercase** `condition` (`new,good,fair,poor,damaged`) — which conflicts with the DB enum! Because `location` is validated in the second call as nullable, submitting empty `location` fails DB `NOT NULL` constraint. `asset_code` and `quantity` are dropped from `$validated`.
  - `update()` has the same conflicting double-validation (omitting `asset_tag` in the second block, still requiring lowercase `condition` and dropping `asset_code`/`quantity`).

### 4.6 Audit Creation & Reconciliation
- `Audit` session created with `status = 'In Progress'`, `audit_date = Carbon::now()`, `audited_by_user_id = Auth::id()`.
- `AuditItem` enforces uniqueness on `(audit_id, asset_id)` with enum statuses: `'Pending'`, `'Found'`, `'Missing'`, `'Damaged'` (default `'Pending'`).
- **Reconciliation & Completion**: **Not implemented.** `AuditController` has stub comments (`// This method saves the status for a single asset in the audit` and `// This method finalizes the audit`) with no method bodies. Completing an audit does not update `assets.condition` or reconcile missing/damaged counts.

---

## 5. Options & Configurations

- **Currency Symbol**: `setting('currency_symbol', '₹')` used in `admin/reports/financial/show.blade.php`.
- **Financial Report Types**: `summary`, `collections`, `defaulters`.
- **Date Range Presets**: `today`, `yesterday`, `this_week`, `last_week`, `last_7_days`, `last_30_days`, `this_month` (default), `last_month`, `this_year`, `last_year`, `custom`.
- **Asset Conditions (DB schema)**: `Good`, `Fair`, `Needs Repair`, `Damaged`, `Missing`.
- **Audit Statuses (DB schema)**: `In Progress`, `Completed`.
- **Audit Item Statuses (DB schema)**: `Pending`, `Found`, `Missing`, `Damaged`.
- **API Pagination**: Clamped between `1` and `50`, default `25` (`per_page` query parameter).
- **Webhooks**: Enabled automatically on all 6 models via `WebhookEnabled` trait (`created`, `updated`, `deleted` events).

---

## 6. User Workflows

### 6.1 Log an Expense
1. Admin/Accountant navigates to `admin/expense-categories` and ensures category exists.
2. Navigates to `admin/expenses/create`, selects category, fills description, amount, expense date, vendor (dropped due to double validation).
3. Submits `POST /admin/expenses` → redirects to `admin.expenses.index` with flash message `'Expense logged successfully.'`.

### 6.2 Generate & Export Financial Report
1. User opens `GET /admin/reports/financial`. No query runs until `report_type` is present.
2. Selects `report_type`, `date_range` (if `custom`, JS shows `start_date`/`end_date` inputs), submits `GET`.
3. Controller parses date range, computes `$reportData`, renders view.
4. For export, user clicks "Export to Excel" (`export=xlsx`):
   - `summary` returns a DomPDF download (`financial-summary-{time}.pdf`) — *even though the button label says "Export to Excel"*.
   - `collections` / `defaulters` attempts `Excel::download(new FinancialReportExport(...))`.

### 6.3 Bulk Import Assets
1. User downloads sample file via `GET /admin/assets/import/sample` (`sample_assets.xlsx`).
2. Uploads spreadsheet via `POST /admin/assets/import` (`file` must be `xlsx`, `xls`, or `csv`).
3. `Excel::import(new AssetsImport, ...)` executes row-by-row validation and inserts `Asset` models.

### 6.4 Conduct a Physical Asset Audit
1. User visits `GET /admin/audits` and clicks start → `POST /admin/audits` creates session and redirects to `admin/audits/{audit}`.
2. Filters assets by `category_id` and/or `location`.
3. *(Blocked in current code)* Clicking Found/Damaged/Missing (`admin.audits.items.store`) or Complete Audit (`admin.audits.complete`) fails with `RouteNotFoundException` because the routes are undefined.

---

## 7. Input & Output

### 7.1 Expense Categories & Expenses
- **Category Input**: `name` (string).
- **Expense Input**: `expense_category_id` (int), `description` (string), `amount` (numeric), `expense_date` (date), `vendor` (nullable string — ignored by 2nd validate), `receipt_number` (nullable string — ignored by `$fillable`).
- **API Output**: `ApiResponse::ok($items, $meta)` for index/show; Redirect responses for store/update/destroy.

### 7.2 Financial Report
- **Web Input**: `report_type` (`summary|collections|defaulters`), `date_range`, `start_date`, `end_date`, optional `export`, optional filters (`fee_category_id`, `batch_id`, `min_amount`, `overdue_only`, `payment_method`).
- **API Input (`GET /api/v1/staff/reports/financial`)**: `from` (default start of month IST), `to` (default today IST).
- **API Output**: `{ "success": true, "data": { "from": "...", "to": "...", "expenses_total": 0.0 }, "error": null, "meta": ... }`.

### 7.3 Assets & Import/Export
- **Asset Input**: `name`, `asset_code`, `asset_category_id`, `location`, `quantity`, `condition`, `purchase_date`, `purchase_price` (plus buggy `asset_tag` requirement in `store()`).
- **Bulk Destroy Input**: `asset_ids` (array of IDs). Output: raw JSON `{"success": bool, "message": string}`.
- **Sample Export Headings (`SampleAssetsExport`)**: `['name', 'asset_code', 'asset_category_id', 'location', 'quantity', 'condition', 'purchase_date', 'purchase_price']`.
- **Import Expected Keys (`AssetsImport`)**: `['name', 'asset_category_id', 'purchase_date', 'cost', 'serial_number']` (sets `status => 'available'`).

### 7.4 Audits
- **Create Input**: None required (`store()` ignores request payload; sets date=now, user=Auth::id, status='In Progress').
- **Show Filters**: `category_id`, `location`.

---

## 8. Validations & Error Handling

| Controller / Class | Rules | Error Handling |
|---|---|---|
| `ExpenseCategoryController` | `store`: `name` `required\|string\|max:255\|unique:expense_categories,name`<br>`update`: unique ignoring `$expenseCategory->id` | Laravel automatic redirect back with errors |
| `ExpenseController` | **1st validate**: `expense_category_id` required/exists, `description` max:255, `amount` min:0, `expense_date` date, `vendor` nullable max:255<br>**2nd validate**: `amount` min:0.01/max:9999999.99, `description` max:500, `expense_date` `before_or_equal:today`, `receipt_number` nullable max:100 | Fails fast on whichever rule rejects first; only 2nd `$validated` persisted |
| `FinancialReportController` | For `date_range === 'custom'`: `start_date` `required\|date`, `end_date` `required\|date\|after_or_equal:start_date` | Automatic validation redirect |
| `AssetCategoryController` | `store`: `name` `required\|string\|max:255\|unique:asset_categories,name`<br>`update`: unique ignoring `$assetCategory->id` | Automatic validation redirect |
| `AssetController@import` | `file`: `required\|file\|mimes:xlsx,xls,csv` | Caught `\Exception`, redirects back with `'Import failed: ' . $e->getMessage()` |
| `AssetController@store/update` | **1st validate**: `name`, `asset_code` (unique), `asset_category_id` exists, `location` required, `quantity` int min:1, `condition` in `['Good','Fair','Needs Repair','Damaged','Missing']`, `purchase_date` nullable, `purchase_price` nullable min:0<br>**2nd validate**: `asset_tag` required/unique (store only), `purchase_date` required `before_or_equal:today`, `purchase_price` required min:0, `condition` in `new,good,fair,poor,damaged`, `location` nullable | **Mutually incompatible** `condition` rules make valid submission impossible via standard form/API |
| `AssetController@bulkDestroy` | Checks `empty($assetIds)` only (no `validate()` rule checking array/integer/exists) | Caught `\Exception`, returns JSON `{success: false, message: ...}` (HTTP 200) |
| `AssetsImport` | `*.name` required max:255, `*.asset_category_id` int exists, `*.purchase_date` date, `*.cost` numeric min:0, `*.serial_number` nullable unique `assets,serial_number` | Throws SQL/validation error because `cost`, `serial_number`, `status` do not exist on `assets` table |

---

## 9. Roles & Permissions

Spatie permissions used (verified against `routes/web.php`, `routes/api_v1_staff.php`, `PermissionController.php`, `PermissionManagementController.php`, `AuthServiceProvider.php`):

- **`manage financials`**
  - Web: `expense-categories.*`, `expenses.*`
  - API: `/api/v1/staff/expense-categories*`, `/api/v1/staff/expenses*`, `/api/v1/staff/lookups/expense_categories`
- **`manage inventory`**
  - Web: `asset-categories.*`, `assets.*`, `assets.import.store`, `assets.import.sample`, `assets.bulkDestroy`, `audits.*`
  - API: `/api/v1/staff/asset-categories*`, `/api/v1/staff/assets*`, `/api/v1/staff/audits*`, `/api/v1/staff/lookups/asset_categories`
- **`manage reports`**
  - Web: `reports.financial.show`, `reports.assets.index`
  - API: `/api/v1/staff/reports/financial`, `/api/v1/staff/reports/assets`
- **Role middleware on unrouted `Accountant\DashboardController`**:
  - `['auth', 'role:accountant|super-admin|college-admin']`
- **API Authentication**: All `/api/v1/staff/*` routes additionally require `auth:sanctum` and `abilities:staff`.

---

## 10. Dependencies & Integrations

- **Internal Models**: `Payment` (`total_income` & collection reports), `ComponentPaymentItem`, `Student`, `StudentFee`, `FeeCategory`, `Batch`, `Course`, `User` (`audited_by_user_id`).
- **Internal Services**: `ComponentFinancialReportService`, `ComponentPaymentService`, `DashboardService`, `DashboardDataService` (Accountant dashboard).
- **Packages**:
  - `maatwebsite/excel` (`Excel::import`, `Excel::download`) for `AssetsImport`, `SampleAssetsExport`, `FinancialReportExport`.
  - DomPDF (`PDF` facade) for `summary_pdf` download.
  - Chart.js (CDN in `admin/reports/financial/show.blade.php`) for expense pie chart.
  - Spatie Laravel Permission for route/controller authorization.
- **Event / Webhook System**: `App\Traits\WebhookEnabled` dispatches `App\Events\EloquentWebhookEvent` on CRUD lifecycle hooks for all 6 models.
- **Legacy Reference**: `CheckFinancialHealth` artisan command depends on `App\Http\Controllers\Admin\InvoiceController@checkFinancialHealth()`.

---

## 11. Database & Data Flow

### 11.1 Tables & Columns

| Table | Migration | Key Columns & Constraints |
|---|---|---|
| `expense_categories` | `2025_06_23_144447` | `id`, `name` (string, unique), timestamps |
| `expenses` | `2025_06_23_144448` | `id`, `expense_category_id` (FK → `expense_categories.id`, **cascade delete**), `description` (string), `amount` (`decimal(10,2)`), `expense_date` (date), `vendor` (nullable string), timestamps |
| `asset_categories` | `2025_06_23_110011` | `id`, `name` (string, unique), timestamps |
| `assets` | `2025_06_23_110303` | `id`, `name` (string), `asset_code` (nullable unique string), `asset_category_id` (FK → `asset_categories.id`, **cascade delete**), `location` (text, NOT NULL), `quantity` (int, default 1), `condition` (enum `['Good','Fair','Needs Repair','Damaged','Missing']`, default `'Good'`), `purchase_date` (nullable date), `purchase_price` (nullable `decimal(10,2)`), timestamps |
| `audits` | `2025_06_23_121508` | `id`, `audit_date` (date), `audited_by_user_id` (FK → `users.id`, cascade delete), `status` (enum `['In Progress','Completed']`, default `'In Progress'`), `notes` (nullable text), timestamps |
| `audit_items` | `2025_06_23_121603` | `id`, `audit_id` (FK → `audits.id`, cascade delete), `asset_id` (FK → `assets.id`, cascade delete), `status` (enum `['Pending','Found','Missing','Damaged']`, default `'Pending'`), `notes` (nullable text), timestamps, `UNIQUE(audit_id, asset_id)` |

### 11.2 Relationships
- `Expense.category()` → `belongsTo(ExpenseCategory::class, 'expense_category_id')`
- `Asset.category()` → `belongsTo(AssetCategory::class, 'asset_category_id')`
- `Audit.user()` → `belongsTo(User::class, 'audited_by_user_id')`
- `Audit.items()` → `hasMany(AuditItem::class)`
- `AuditItem.audit()` → `belongsTo(Audit::class)`
- `AuditItem.asset()` → `belongsTo(Asset::class)`

*(Note: `ExpenseCategory` and `AssetCategory` do not define inverse `hasMany` relations.)*

---

## 12. Edge Cases

1. **Cascade Deletion Risk**: Deleting an `ExpenseCategory` or `AssetCategory` silently cascades and deletes **all** linked `expenses` or `assets` (and in turn `audit_items`) with no warning or soft-delete protection.
2. **Audit Unique Constraint**: `audit_items` enforces `UNIQUE(audit_id, asset_id)`. Any future save handler must use `updateOrCreate` rather than `create` to allow changing an asset's audit status.
3. **Audit Location `LIKE` Injection Guard**: `AuditController@show` properly escapes `%`, `_`, and `\` using `addcslashes($request->location, '%_\\')`.
4. **Zero-Value Financial Calculations**: `ComponentFinancialReportService` guards against division by zero when computing `average_outstanding_per_student`, `average_payment_amount`, and percentages.
5. **Bulk Destroy Without Validation**: Sending non-array `asset_ids` (e.g., string or null) triggers unhandled query error caught by `try/catch`, returning HTTP 200 `{success: false}`.
6. **Payment Type Asymmetry**: `FinancialReportController@generateSummaryReport` sums **all** `Payment` records regardless of `payment_type`, whereas `generateCollectionReport` filters strictly `payment_type = 'component'`.
7. **Empty `location` in Asset Store**: 2nd validation allows `location` as nullable, but DB column `assets.location` is `NOT NULL`.
8. **Expense `amount` Column Overflow**: 2nd validation allows `max:9999999.99`, which fits `decimal(10,2)` (max `99999999.99`).

---

## 13. Existing Functionality Verification

### 13.1 Feature Checklist
- [x] Expense category CRUD (web) + API index/show
- [x] Expense list/delete (web) + API index/show
- [x] Asset category CRUD (web, except missing `edit` view) + API index/show
- [x] Asset list/delete/bulk-destroy/sample download (web) + API index/show/sample
- [x] Asset report filtering by category and condition (web)
- [x] Financial summary calculation (`total_income`, `total_expenses`, `net_profit`, category chart data)
- [x] Component-based collection & defaulter report service logic (`ComponentFinancialReportService`)
- [x] Audit session list, create, and checklist view with filtering
- [x] CLI `finance:health-check` command (legacy invoice-based)

### 13.2 Verified Discrepancies, Bugs & Gaps

| # | Severity | Area | Finding (Grounded in Code) |
|---|---|---|---|
| 1 | **Critical** | `AssetController@store` & `update` | Double `$request->validate()` with **mutually exclusive** `condition` rules: 1st requires `'Good','Fair','Needs Repair','Damaged','Missing'` (matching DB enum), 2nd requires `'new','good','fair','poor','damaged'` (never passes together!). 2nd also requires non-existent `asset_tag` column on `store()` and drops `asset_code`, `quantity`. |
| 2 | **Critical** | `ExpenseController@store` & `update` | Double `$request->validate()`: 1st validates `vendor` (real DB column), 2nd overwrites `$validated` with non-existent `receipt_number` column — `vendor` is never saved. |
| 3 | **Critical** | `AssetsImport` vs `SampleAssetsExport` | `AssetsImport` expects `cost`, `serial_number`, `status` (none exist in `assets` table or `Asset::$fillable`), while `SampleAssetsExport` outputs `name`, `asset_code`, `asset_category_id`, `location`, `quantity`, `condition`, `purchase_date`, `purchase_price`. Import will fail on every file. |
| 4 | **Critical** | `AuditController` & `admin/audits/show.blade.php` | Audit item recording (`admin.audits.items.store`) and completion (`admin.audits.complete`) routes and controller methods are **missing** (stub comments only). Opening an audit session in the browser throws `RouteNotFoundException`. |
| 5 | **Critical** | `FinancialReportController` vs View & Export | Controller migrated `collections`/`defaulters` to `ComponentFinancialReportService` (returning nested arrays), but `admin/reports/financial/show.blade.php` and `FinancialReportExport` still expect legacy invoice-based Eloquent objects (`$payment->invoice`, `$student->total_due`). |
| 6 | **Critical** | Missing Blade Views | `admin/reports/financial/summary_pdf.blade.php` (PDF export), `admin/assets/show.blade.php`, `admin/asset_categories/edit.blade.php`, and `accountant/dashboard/index.blade.php` (only `accountant/dashboard.blade.php` exists) are missing. |
| 7 | **High** | Staff API v1 Violations | `StaffFinanceAssetsController` and `StaffSystemAdminController` delegate write endpoints (`store*`, `update*`, `destroy*`, `importAssets`, `storeAudit`) and `assetsReport` directly to Admin web controllers returning **Blade views or HTTP redirects** instead of `ApiResponse` JSON. `bulkDestroyAssets` returns raw JSON without the `{success,data,error,meta}` envelope. |
| 8 | **High** | `Accountant\DashboardController` | Completely **unrouted** in `routes/web.php`, returns wrong view path, references unimported `FeeCategory` class (no `use App\Models\FeeCategory;`), and has ~8 stubbed helper methods returning `[]`/`0` or hardcoded `85.5`. |
| 9 | **Medium** | `FinancialReportController` Export Button | View button reads "Export to Excel" (`export=xlsx`) even for `summary`, which actually downloads a PDF (and fails because `summary_pdf` view is missing). |
| 10 | **Medium** | `StaffFinanceAssetsController@financialReport` | Injects `ComponentFinancialReportService` but never uses it; returns only `from`, `to`, and `expenses_total` (no income, profit, or category breakdown). |
| 11 | **Medium** | `ComponentFinancialReportService` vs `Accountant\DashboardController` | Conflicting defaulter severity thresholds between the two classes (`days >= 90 / amount >= 50k` vs `days > 60 / amount > 25k`). |
| 12 | **Low** | Missing Capabilities | No expense approval workflow, no asset depreciation, no user/department asset assignment, no soft deletes on categories/expenses/assets, no unit/feature tests for Module 08 write paths. |
