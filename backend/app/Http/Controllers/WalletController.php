<?php

namespace App\Http\Controllers;

use App\Http\Resources\WalletResource;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request): WalletResource
    {
        $user = $request->user();
        $wallet = $user->wallet()->with('user.beneficiaries:id,name,email')->firstOrFail();

        return new WalletResource($wallet);
    }
}
