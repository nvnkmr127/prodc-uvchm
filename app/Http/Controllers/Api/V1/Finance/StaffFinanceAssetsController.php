<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Http\Controllers\Admin\AssetCategoryController;
use App\Http\Controllers\Admin\AssetController;
use App\Http\Controllers\Admin\AssetReportController;
use App\Http\Controllers\Admin\ExpenseCategoryController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\ComponentFinancialReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffFinanceAssetsController extends Controller
{
    public function assetCategories(): JsonResponse
    {
        return ApiResponse::ok(AssetCategory::orderBy('name')->get());
    }

    public function storeAssetCategory(Request $request): mixed
    {
        return app(AssetCategoryController::class)->store($request);
    }

    public function showAssetCategory(AssetCategory $assetCategory): JsonResponse
    {
        return ApiResponse::ok($assetCategory);
    }

    public function updateAssetCategory(Request $request, AssetCategory $assetCategory): mixed
    {
        return app(AssetCategoryController::class)->update($request, $assetCategory);
    }

    public function destroyAssetCategory(AssetCategory $assetCategory): mixed
    {
        return app(AssetCategoryController::class)->destroy($assetCategory);
    }

    public function assets(Request $request): JsonResponse
    {
        $p = Asset::with('category:id,name')->latest('id')->paginate(max(1, min(50, $request->integer('per_page', 25))));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeAsset(Request $request): mixed
    {
        return app(AssetController::class)->store($request);
    }

    public function showAsset(Asset $asset): JsonResponse
    {
        return ApiResponse::ok($asset->load('category:id,name'));
    }

    public function updateAsset(Request $request, Asset $asset): mixed
    {
        return app(AssetController::class)->update($request, $asset);
    }

    public function destroyAsset(Asset $asset): mixed
    {
        return app(AssetController::class)->destroy($asset);
    }

    public function bulkDestroyAssets(Request $request): mixed
    {
        return app(AssetController::class)->bulkDestroy($request);
    }

    public function importAssets(Request $request): mixed
    {
        return app(AssetController::class)->import($request);
    }

    public function downloadAssetSample(): mixed
    {
        return app(AssetController::class)->downloadSample();
    }

    public function expenseCategories(): JsonResponse
    {
        return ApiResponse::ok(ExpenseCategory::orderBy('name')->get());
    }

    public function storeExpenseCategory(Request $request): mixed
    {
        return app(ExpenseCategoryController::class)->store($request);
    }

    public function showExpenseCategory(ExpenseCategory $expenseCategory): JsonResponse
    {
        return ApiResponse::ok($expenseCategory);
    }

    public function updateExpenseCategory(Request $request, ExpenseCategory $expenseCategory): mixed
    {
        return app(ExpenseCategoryController::class)->update($request, $expenseCategory);
    }

    public function destroyExpenseCategory(ExpenseCategory $expenseCategory): mixed
    {
        return app(ExpenseCategoryController::class)->destroy($expenseCategory);
    }

    public function expenses(Request $request): JsonResponse
    {
        $p = Expense::latest('id')->paginate(max(1, min(50, $request->integer('per_page', 25))));

        return ApiResponse::ok($p->items(), ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]);
    }

    public function storeExpense(Request $request): mixed
    {
        return app(ExpenseController::class)->store($request);
    }

    public function showExpense(Expense $expense): JsonResponse
    {
        return ApiResponse::ok($expense);
    }

    public function updateExpense(Request $request, Expense $expense): mixed
    {
        return app(ExpenseController::class)->update($request, $expense);
    }

    public function destroyExpense(Expense $expense): mixed
    {
        return app(ExpenseController::class)->destroy($expense);
    }

    public function assetsReport(Request $request): mixed
    {
        return app(AssetReportController::class)->index($request);
    }

    public function financialReport(Request $request, ComponentFinancialReportService $reportService): JsonResponse
    {
        $from = $request->input('from', now('Asia/Kolkata')->startOfMonth()->toDateString());
        $to = $request->input('to', now('Asia/Kolkata')->toDateString());

        $expensesTotal = (float) Expense::whereBetween('expense_date', [$from, $to])->sum('amount');

        return ApiResponse::ok([
            'from' => $from,
            'to' => $to,
            'expenses_total' => round($expensesTotal, 2),
        ]);
    }
}
