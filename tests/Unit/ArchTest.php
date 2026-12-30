<?php

/*
|--------------------------------------------------------------------------
| Architecture rules
|--------------------------------------------------------------------------
|
| Cheap guards that keep the codebase consistent as it grows.
|
*/

arch('debugging helpers are never committed')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r', 'die', 'exit'])
    ->not->toBeUsed();

arch('controllers are named consistently')
    ->expect('App\Http\Controllers')
    ->toHaveSuffix('Controller');

arch('API v1 controllers extend the base controller')
    ->expect('App\Http\Controllers\Api\V1')
    ->toExtend('App\Http\Controllers\Controller');

arch('env() is only read inside configuration files')
    ->expect('env')
    ->not->toBeUsed()
    ->ignoring('config');
