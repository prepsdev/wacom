<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Signature;

class SignatureController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'tanda_tangan' => 'required|string'
        ]);

        $signature = Signature::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Signature saved successfully',
            'data' => $signature
        ], 201);
    }
}
