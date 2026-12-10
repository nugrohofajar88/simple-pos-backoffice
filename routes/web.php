<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\IngredientController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\ModifierGroupController;
use App\Http\Controllers\ModifierOptionController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OtherIncomeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RecipeItemController;
use App\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/cashier', [CashierController::class, 'create'])->name('cashier.index');
    Route::post('/cashier', [CashierController::class, 'store'])->name('cashier.store');

    Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
    Route::post('/menu/categories', [CategoryController::class, 'store'])->name('menu.categories.store');
    Route::put('/menu/categories/{category}', [CategoryController::class, 'update'])->name('menu.categories.update');
    Route::delete('/menu/categories/{category}', [CategoryController::class, 'destroy'])->name('menu.categories.destroy');

    Route::post('/menu/products', [ProductController::class, 'store'])->name('menu.products.store');
    Route::get('/menu/products/{product}/edit', [ProductController::class, 'edit'])->name('menu.products.edit');
    Route::put('/menu/products/{product}', [ProductController::class, 'update'])->name('menu.products.update');
    Route::delete('/menu/products/{product}', [ProductController::class, 'destroy'])->name('menu.products.destroy');

    Route::post('/menu/products/{product}/modifier-groups', [ModifierGroupController::class, 'store'])->name('menu.modifier-groups.store');
    Route::put('/menu/modifier-groups/{modifierGroup}', [ModifierGroupController::class, 'update'])->name('menu.modifier-groups.update');
    Route::delete('/menu/modifier-groups/{modifierGroup}', [ModifierGroupController::class, 'destroy'])->name('menu.modifier-groups.destroy');

    Route::post('/menu/modifier-groups/{modifierGroup}/options', [ModifierOptionController::class, 'store'])->name('menu.modifier-options.store');
    Route::put('/menu/modifier-options/{modifierOption}', [ModifierOptionController::class, 'update'])->name('menu.modifier-options.update');
    Route::delete('/menu/modifier-options/{modifierOption}', [ModifierOptionController::class, 'destroy'])->name('menu.modifier-options.destroy');

    Route::get('/ingredients', [IngredientController::class, 'index'])->name('ingredients.index');
    Route::post('/ingredients', [IngredientController::class, 'store'])->name('ingredients.store');
    Route::put('/ingredients/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
    Route::delete('/ingredients/{ingredient}', [IngredientController::class, 'destroy'])->name('ingredients.destroy');

    Route::post('/menu/products/{product}/recipe-items', [RecipeItemController::class, 'store'])->name('menu.recipe-items.store');
    Route::put('/menu/recipe-items/{recipeItem}', [RecipeItemController::class, 'update'])->name('menu.recipe-items.update');
    Route::delete('/menu/recipe-items/{recipeItem}', [RecipeItemController::class, 'destroy'])->name('menu.recipe-items.destroy');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order}/customer', [OrderController::class, 'updateCustomer'])->name('orders.update-customer');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
    Route::post('/orders/{order}/confirm', [OrderController::class, 'confirm'])->name('orders.confirm');
    Route::post('/orders/{order}/propose-delivery-fee', [OrderController::class, 'proposeDeliveryFee'])->name('orders.propose-delivery-fee');
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->name('orders.complete');
    Route::post('/orders/{order}/reject', [OrderController::class, 'reject'])->name('orders.reject');

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    Route::get('/other-incomes', [OtherIncomeController::class, 'index'])->name('other-incomes.index');
    Route::post('/other-incomes', [OtherIncomeController::class, 'store'])->name('other-incomes.store');
    Route::delete('/other-incomes/{otherIncome}', [OtherIncomeController::class, 'destroy'])->name('other-incomes.destroy');

    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings/token', [SettingController::class, 'generateToken'])->name('settings.token');
    Route::post('/settings/admin-whatsapp', [SettingController::class, 'updateAdminWhatsapp'])->name('settings.admin-whatsapp');
    Route::post('/settings/reset', [SettingController::class, 'resetData'])->name('settings.reset');
});
