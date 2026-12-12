<?php

namespace App\Http\Controllers;

use App\Readings\StacksSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stacks' "Send to Ibid" button calls this so a new or edited transcription
 * shows up at once instead of at the next 10-minute sync. It only starts the
 * usual sync (which copies texts to the owner alone); it is authenticated
 * with the same read-only Stacks token Ibid uses to read Stacks.
 */
class StacksController extends Controller
{
    public function sync(Request $request, StacksSync $stacks): JsonResponse
    {
        $token = (string) config('bas.stacks.token');
        $given = (string) $request->bearerToken();
        if ($token === '' || $given === '' || ! hash_equals($token, $given)) {
            abort(401);
        }

        $counts = $stacks->sync();
        if ($counts === null) {
            return response()->json(['error' => 'Ibid could not reach Stacks, or the owner has no Ibid account.'], 503);
        }

        return response()->json($counts);
    }
}
