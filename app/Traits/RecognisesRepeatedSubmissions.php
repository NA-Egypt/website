<?php

namespace App\Traits;

use Illuminate\Http\Request;

/**
 * Recognises the same page sending the same answers again: a second tap, a
 * refresh, or a retry after a lost connection.
 */
trait RecognisesRepeatedSubmissions
{
    /**
     * A cache key for these answers from this page. Null for pages without a
     * token, such as those opened before this was added. Changed answers give
     * another key, so they are never mistaken for a repeat.
     */
    private function sentKey(Request $request, int|string $form, array $answers): ?string
    {
        $token = $request->input('submission_token');

        return is_string($token) && $token !== ''
            ? 'form-sent:'.$form.':'.hash('sha256', $token.json_encode($answers))
            : null;
    }
}
