<?php

use Versioon\MenuBuilder\MenuBuilder;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tool API Routes
|--------------------------------------------------------------------------
|
| Here is where you may register API routes for your tool. These routes
| are loaded by the ServiceProvider of your tool. They are protected
| by your tool's "Authorize" middleware by default. Now, go build!
|
*/


Route::get('/menus', [MenuBuilder::getMenuController(), 'getMenus']);
Route::get('/menu/{menu}', [MenuBuilder::getMenuController(), 'getMenuItems']);

Route::post('/items/resolve', [MenuBuilder::getMenuController(), 'resolveMenuItem']);
Route::post('/items/preview', [MenuBuilder::getMenuController(), 'previewMenuItem']);
Route::post('/items/prefill', [MenuBuilder::getMenuController(), 'prefillMenuItems']);

Route::get('/menu-item-types/{menu}', [MenuBuilder::getMenuController(), 'getMenuItemTypes']);
