<?php

use App\Modules\Sipzakat\Http\Controllers\WorkspaceController as C;
use Illuminate\Support\Facades\Route;

Route::get('overview', [C::class, 'overview']);
Route::post('calculations', [C::class, 'calculate']);
Route::get('references', [C::class, 'references']);
Route::post('references', [C::class, 'createReference']);
Route::get('muzakkis', [C::class, 'muzakkiIndex']);
Route::post('muzakkis', [C::class, 'saveMuzakki']);
Route::get('muzakkis/{id}', [C::class, 'muzakkiShow']);
Route::patch('muzakkis/{id}', [C::class, 'saveMuzakki']);
Route::get('incomes', [C::class, 'incomeIndex']);
Route::post('incomes', [C::class, 'saveIncome']);
Route::get('incomes/{id}', [C::class, 'incomeShow']);
Route::get('incomes/{id}/signature', [C::class, 'incomeSignature']);
Route::patch('incomes/{id}', [C::class, 'saveIncome']);
