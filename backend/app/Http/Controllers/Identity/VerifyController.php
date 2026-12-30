<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityCard;
use App\Models\School;
use App\Services\Identity\IdentityPhoto;
use App\Services\Identity\IdentityProfile;
use App\Support\SchoolLetterhead;
use Illuminate\Http\JsonResponse;

/**
 * What anyone scanning a card's QR code sees. No sign-in: the unguessable token on the card is the key.
 * A card that is not valid reveals nothing about the person.
 */
class VerifyController extends Controller
{
    public function __invoke(string $school, string $token): JsonResponse
    {
        $record = School::where('slug', $school)->first();
        if (! $record || ! preg_match('/^[a-f0-9]{40}$/D', $token)) {
            return $this->notFound();
        }

        // The address names the school. A signed-in visitor's own school must not change the answer.
        $card = IdentityCard::allSchools()->where('school_id', $record->id)->where('token_hash', hash('sha256', $token))->first();
        if (! $card) {
            return $this->notFound();
        }
        $identity = $card->identity()->withoutGlobalScope('school')->with(IdentityProfile::RELATIONS)->first();
        $valid = in_array($card->effective_status, ['printed', 'active'], true)
            && $record->is_active && IdentityProfile::of($identity)['holder_active'];

        $response = [
            'valid' => $valid,
            'status' => $valid ? 'valid' : ($card->effective_status === 'approved' ? 'not_issued' : $card->effective_status),
            'school' => SchoolLetterhead::for($record)['name'],
            'serial_number' => $card->serial_number,
        ];
        if ($valid) {
            $details = $card->snapshot;
            $response += [
                'full_name' => $details['full_name'], 'number' => $details['number'], 'category' => $details['category'],
                'designation' => $details['designation'], 'unit' => $details['unit'],
                'valid_until' => $card->valid_until->toDateString(),
                'photo' => IdentityPhoto::dataUri('local', $card->photo_path),
            ];
        } elseif (in_array($card->effective_status, ['printed', 'active'], true)) {
            $response['status'] = 'holder_inactive';
        }

        return response()->json($response)->header('Cache-Control', 'no-store');
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['valid' => false, 'status' => 'not_found'], 404)->header('Cache-Control', 'no-store');
    }
}
