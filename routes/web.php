<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\ProfileController;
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

        Route::view('/despensa', 'sections.pantry')->name('despensa');
        Route::view('/compras', 'sections.shopping')->name('compras');
        Route::view('/ofertas', 'sections.offers')->name('ofertas');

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
