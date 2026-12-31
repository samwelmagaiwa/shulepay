<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Identity\IdentitySignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A head of school's own signature. Nobody can read, set or remove anybody else's. */
class SignatureController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()
            ->json(['signature' => IdentitySignature::dataUri($request->user())])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['signature' => 'required|file|mimes:jpg,jpeg,png,webp|max:2048']);
        IdentitySignature::store($request->user(), $request->file('signature'));
        AuditLogger::log('identity.signature_saved');

        return $this->show($request);
    }

    public function destroy(Request $request): JsonResponse
    {
        IdentitySignature::delete($request->user());
        AuditLogger::log('identity.signature_removed');

        return $this->show($request);
    }
}
