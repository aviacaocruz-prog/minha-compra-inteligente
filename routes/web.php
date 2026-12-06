<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FoodController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\PriceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ShoppingListController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [LoginController::class, 'create'])->name('login');
    Route::post('/entrar', [LoginController::class, 'store']);

    Route::get('/cadastrar', [RegisterController::class, 'create'])->name('register');
    Route::post('/cadastrar', [RegisterController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/esqueci-senha', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/esqueci-senha', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::get('/redefinir-senha/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/redefinir-senha', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::get('/offline', fn () => view('offline'))->name('offline');
Route::view('/termos', 'legal.terms')->name('termos');
Route::view('/privacidade', 'legal.privacy')->name('privacidade');

Route::middleware('auth')->group(function () {
    Route::post('/sair', [LoginController::class, 'destroy'])->name('logout');

    // Família: criar, entrar por código ou por link de convite.
    Route::get('/familia/nova', [FamilyController::class, 'create'])->name('familia.criar');
    Route::post('/familia', [FamilyController::class, 'store'])->name('familia.store');
    Route::post('/familia/entrar', [FamilyController::class, 'join'])
        ->middleware('throttle:10,1')->name('familia.entrar');
    Route::get('/convite/{code}', [FamilyController::class, 'showInvite'])->name('convite.ver');
    Route::post('/convite/{code}', [FamilyController::class, 'acceptInvite'])
        ->middleware('throttle:10,1')->name('convite.aceitar');

    Route::middleware('family')->group(function () {
        Route::get('/', DashboardController::class)->name('inicio');

        // Despensa (estoque doméstico)
        Route::get('/despensa', [ProductController::class, 'index'])->name('despensa');
        Route::get('/despensa/produtos/novo', [ProductController::class, 'create'])->name('despensa.produtos.create');
        Route::post('/despensa/produtos', [ProductController::class, 'store'])->name('despensa.produtos.store');
        Route::get('/despensa/produtos/{product}', [ProductController::class, 'show'])->name('despensa.produtos.show');
        Route::get('/despensa/produtos/{product}/editar', [ProductController::class, 'edit'])->name('despensa.produtos.edit');
        Route::put('/despensa/produtos/{product}', [ProductController::class, 'update'])->name('despensa.produtos.update');
        Route::delete('/despensa/produtos/{product}', [ProductController::class, 'destroy'])->name('despensa.produtos.destroy');
        Route::post('/despensa/produtos/{product}/movimentar', [ProductController::class, 'move'])->name('despensa.produtos.mover');

        // Compras: listas, modo compras e histórico
        Route::get('/compras', [ShoppingListController::class, 'index'])->name('compras');
        Route::post('/compras/listas', [ShoppingListController::class, 'store'])->name('compras.listas.store');
        Route::post('/compras/listas/gerar', [ShoppingListController::class, 'generate'])->name('compras.listas.gerar');
        Route::get('/compras/estabelecimentos', [StoreController::class, 'index'])->name('compras.estabelecimentos');
        Route::post('/compras/estabelecimentos', [StoreController::class, 'store'])->name('compras.estabelecimentos.store');
        Route::put('/compras/estabelecimentos/{store}', [StoreController::class, 'update'])->name('compras.estabelecimentos.update');
        Route::delete('/compras/estabelecimentos/{store}', [StoreController::class, 'destroy'])->name('compras.estabelecimentos.destroy');
        Route::get('/compras/precos', [PriceController::class, 'index'])->name('compras.precos');
        Route::get('/compras/financeiro', FinanceController::class)->name('compras.financeiro');
        Route::get('/compras/cupom', [ReceiptController::class, 'create'])->name('compras.cupom');
        Route::post('/compras/cupom/ler', [ReceiptController::class, 'read'])->middleware('throttle:20,1')->name('compras.cupom.ler');
        Route::post('/compras/cupom/foto', [ReceiptController::class, 'photo'])->middleware('throttle:ia')->name('compras.cupom.foto');
        Route::post('/compras/cupom/colar', [ReceiptController::class, 'paste'])->middleware('throttle:20,1')->name('compras.cupom.colar');
        Route::post('/compras/cupom/manual', [ReceiptController::class, 'manual'])->name('compras.cupom.manual');
        Route::get('/compras/cupom/revisar', [ReceiptController::class, 'review'])->name('compras.cupom.revisar');
        Route::post('/compras/cupom/salvar', [ReceiptController::class, 'store'])->name('compras.cupom.salvar');
        Route::post('/compras/cupom/descartar', [ReceiptController::class, 'discard'])->name('compras.cupom.descartar');
        Route::get('/compras/historico/{purchase}', [PurchaseController::class, 'show'])->name('compras.compras.show');

        Route::scopeBindings()->group(function () {
            Route::get('/compras/listas/{list}', [ShoppingListController::class, 'show'])->name('compras.listas.show');
            Route::patch('/compras/listas/{list}', [ShoppingListController::class, 'update'])->name('compras.listas.update');
            Route::delete('/compras/listas/{list}', [ShoppingListController::class, 'destroy'])->name('compras.listas.destroy');
            Route::post('/compras/listas/{list}/itens', [ShoppingListController::class, 'addItem'])->name('compras.listas.itens.store');
            Route::patch('/compras/listas/{list}/itens/{item}', [ShoppingListController::class, 'updateItem'])->name('compras.listas.itens.update');
            Route::delete('/compras/listas/{list}/itens/{item}', [ShoppingListController::class, 'removeItem'])->name('compras.listas.itens.destroy');
            Route::get('/compras/listas/{list}/modo-compras', [ShoppingListController::class, 'shoppingMode'])->name('compras.listas.modo');
            Route::post('/compras/listas/{list}/codigo', [ShoppingListController::class, 'scan'])->name('compras.listas.codigo');
            Route::post('/compras/listas/{list}/pausar', [ShoppingListController::class, 'pause'])->name('compras.listas.pausar');
            Route::post('/compras/listas/{list}/finalizar', [ShoppingListController::class, 'finish'])->name('compras.listas.finalizar');
        });

        // Ofertas: encartes e promoções comparados com o histórico da família
        Route::get('/ofertas', [OfferController::class, 'index'])->name('ofertas');
        Route::get('/ofertas/nova', [OfferController::class, 'create'])->name('ofertas.nova');
        Route::post('/ofertas', [OfferController::class, 'store'])->name('ofertas.store');
        Route::post('/ofertas/encarte', [OfferController::class, 'import'])->middleware('throttle:ia')->name('ofertas.encarte');
        Route::get('/ofertas/encarte/revisar', [OfferController::class, 'review'])->name('ofertas.encarte.revisar');
        Route::post('/ofertas/encarte/salvar', [OfferController::class, 'storeImported'])->name('ofertas.encarte.salvar');
        Route::post('/ofertas/encarte/descartar', [OfferController::class, 'discard'])->name('ofertas.encarte.descartar');
        Route::patch('/ofertas/{offer}', [OfferController::class, 'update'])->name('ofertas.update');
        Route::delete('/ofertas/{offer}', [OfferController::class, 'destroy'])->name('ofertas.destroy');
        Route::post('/ofertas/{offer}/lista', [OfferController::class, 'addToList'])->name('ofertas.lista');

        // Alimentação: receitas e congelados
        Route::get('/despensa/alimentacao', [FoodController::class, 'index'])->name('despensa.alimentacao');
        Route::post('/despensa/alimentacao/sugerir', [FoodController::class, 'suggest'])->middleware('throttle:ia')->name('despensa.alimentacao.sugerir');
        Route::post('/despensa/receitas', [FoodController::class, 'store'])->name('despensa.receitas.store');
        Route::get('/despensa/receitas/{recipe}', [FoodController::class, 'show'])->name('despensa.receitas.show');
        Route::delete('/despensa/receitas/{recipe}', [FoodController::class, 'destroy'])->name('despensa.receitas.destroy');
        Route::post('/despensa/receitas/{recipe}/lista', [FoodController::class, 'addMissingToList'])->name('despensa.receitas.lista');

        // Avisos dentro do app
        Route::get('/avisos', [NotificationController::class, 'index'])->name('avisos');
        Route::post('/avisos/lidos', [NotificationController::class, 'markAllRead'])->name('avisos.lidos');
        Route::get('/avisos/{id}', [NotificationController::class, 'open'])->name('avisos.abrir');

        // Backup e dados pessoais (LGPD)
        Route::get('/perfil/backup', [DataExportController::class, 'backup'])->middleware('throttle:10,1')->name('perfil.backup');
        Route::get('/perfil/compras.csv', [DataExportController::class, 'purchasesCsv'])->middleware('throttle:10,1')->name('perfil.compras.csv');

        Route::get('/perfil', [ProfileController::class, 'show'])->name('perfil');
        Route::patch('/perfil', [ProfileController::class, 'update'])->name('perfil.update');
        Route::put('/perfil/senha', [ProfileController::class, 'updatePassword'])->name('perfil.senha');
        Route::delete('/perfil', [ProfileController::class, 'destroy'])->name('perfil.destroy');

        Route::patch('/familia', [FamilyController::class, 'update'])->name('familia.update');
        Route::post('/familia/trocar/{family}', [FamilyController::class, 'switch'])->name('familia.trocar');
        Route::post('/familia/convite/novo', [FamilyController::class, 'regenerateInvite'])->name('familia.convite.novo');
        Route::delete('/familia/membros/{member}', [FamilyController::class, 'removeMember'])->name('familia.membros.remover');
        Route::post('/familia/sair', [FamilyController::class, 'leave'])->name('familia.sair');
    });
});
