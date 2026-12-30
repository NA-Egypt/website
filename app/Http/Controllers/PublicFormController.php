<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\CustomForm;
use App\Models\CustomFormSubmission;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PublicFormController extends Controller
{
    public function show($slug)
    {
        $form = CustomForm::where('slug', $slug)->firstOrFail();

        // Archived forms show the closed/archived public notice
        if ($form->isArchived()) {
            return response()->view('forms.archived', compact('form'), 200);
        }

        // Draft/unpublished forms are only viewable by owner/admin
        if ($form->status !== 'published') {
            if (! auth()->check()) {
                abort(403, 'This form is currently a draft and not open to the public.');
            }
            $user = auth()->user();
            if (! $user->hasRole('super admin') && $form->user_id !== $user->id) {
                abort(403, 'This form is currently a draft.');
            }
        }

        // Increment views
        $form->increment('views');

        // Load fields
        $form->load('fields');

        // Every option: the page searches inside this list, so one left out cannot be chosen.
        $entities = [];
        foreach ($form->fields as $field) {
            if ($field->type === 'groups') {
                $entities['groups'] = Group::orderBy('ar_name')->get();
            } elseif ($field->type === 'cities') {
                $entities['cities'] = City::orderBy('ar_name')->get();
            } elseif ($field->type === 'neighborhoods') {
                $entities['neighborhoods'] = Neighborhood::orderBy('ar_name')->get();
            } elseif ($field->type === 'committees') {
                $entities['committees'] = ServiceCommittee::orderBy('ar_name')->get();
            } elseif ($field->type === 'servicebodies') {
                $entities['servicebodies'] = ServiceBody::orderBy('ar_name')->get();
            }
        }

        return view('forms.show', compact('form', 'entities'));
    }

    public function submit(Request $request, $slug)
    {
        $form = CustomForm::where('slug', $slug)->firstOrFail();

        if ($form->isArchived()) {
            return redirect()->route('forms.show.public', $slug)
                ->with('error', __('messages.form_archived_notice_desc'));
        }

        if ($form->status !== 'published') {
            if (! auth()->check()) {
                abort(403, 'This form is not active.');
            }
            $user = auth()->user();
            if (! $user->hasRole('super admin') && $form->user_id !== $user->id) {
                abort(403, 'This form is not active.');
            }
        }

        $form->load('fields');

        // Build validation rules dynamically
        $rules = [];
        $messages = [];
        $attributes = [];
        foreach ($form->fields as $field) {
            if (in_array($field->type, ['section_header', 'static_text'])) {
                continue;
            }
            $fieldName = 'field_'.$field->id;
            // Messages name the question, never "field_12".
            $attributes[$fieldName] = $attributes[$fieldName.'_answer'] = $attributes[$fieldName.'_other'] = $field->label;
            $requiredMessage = __($field->hasChoices() ? 'messages.public_form.choose' : 'messages.public_form.required');

            if ($field->type === 'yes_no_textbox') {
                $hasAnswerDirect = $request->has($fieldName);
                $answerFieldKey = $hasAnswerDirect ? $fieldName : ($fieldName.'_answer');
                if ($field->required) {
                    $rules[$answerFieldKey] = 'required|in:yes,no';
                    $messages[$answerFieldKey.'.required'] = $requiredMessage;
                } else {
                    $rules[$answerFieldKey] = 'nullable|in:yes,no';
                }
            } elseif ($field->type === 'table') {
                if ($field->required) {
                    $rules[$fieldName] = 'required|array|min:1';
                    $messages[$fieldName.'.required'] = $requiredMessage;
                } else {
                    $rules[$fieldName] = 'nullable|array';
                }
            } else {
                $rule = [];
                if ($field->required) {
                    $rule[] = 'required';
                } else {
                    $rule[] = 'nullable';
                }

                if ($field->type === 'email') {
                    $rule[] = 'email';
                } elseif ($field->type === 'number') {
                    $rule[] = 'numeric';
                } elseif ($field->type === 'date') {
                    $rule[] = 'date';
                }

                $rules[$fieldName] = implode('|', $rule);
                $messages[$fieldName.'.required'] = $requiredMessage;
                $messages[$fieldName.'.email'] = __('messages.public_form.email');
                $messages[$fieldName.'.numeric'] = __('messages.public_form.number');
                $messages[$fieldName.'.date'] = __('messages.public_form.date');

                // If "Other" is chosen for dynamic or select field, validate other text input if field is required
                if ($field->required && $request->input($fieldName) === '__other__') {
                    $rules[$fieldName.'_other'] = 'required|string|max:255';
                    $messages[$fieldName.'_other.required'] = __('messages.public_form.other');
                }
            }
        }

        $validated = $request->validate($rules, $messages, $attributes);

        // Map request inputs back to field IDs
        $submissionData = [];
        foreach ($form->fields as $field) {
            if (in_array($field->type, ['section_header', 'static_text'])) {
                continue;
            }
            $fieldName = 'field_'.$field->id;

            if ($field->type === 'yes_no_textbox') {
                $answer = $request->input($fieldName.'_answer', $request->input($fieldName));
                $details = $request->input($fieldName.'_details');
                if ($answer) {
                    $submissionData[$field->id] = [
                        'answer' => $answer,
                        'details' => $answer === 'yes' ? $details : null,
                    ];
                } else {
                    $submissionData[$field->id] = null;
                }
            } elseif ($field->type === 'table') {
                $rawRows = $request->input($fieldName, []);
                $cleanRows = [];
                if (is_array($rawRows)) {
                    foreach ($rawRows as $row) {
                        if (is_array($row)) {
                            // Filter out empty rows
                            $hasContent = false;
                            foreach ($row as $cell) {
                                if (trim((string) $cell) !== '') {
                                    $hasContent = true;
                                    break;
                                }
                            }
                            if ($hasContent) {
                                $cleanRows[] = $row;
                            }
                        }
                    }
                }
                $submissionData[$field->id] = $cleanRows;
            } else {
                $val = $request->input($fieldName);
                if ($val === '__other__') {
                    $otherText = $request->input($fieldName.'_other');
                    $submissionData[$field->id] = ! empty($otherText) ? trim($otherText) : 'Other';
                } else {
                    $submissionData[$field->id] = $val;
                }
            }
        }

        // The same page sending the same answers again (a second tap, a refresh) is one response.
        // Changed answers are a new one: people go back to register the next person.
        $sentKey = $this->sentKey($request, $form, $submissionData);
        if ($sentKey !== null && ! Cache::add($sentKey, true, now()->addDay())) {
            return $this->toThanks($request, $form);
        }

        try {
            $submission = CustomFormSubmission::create([
                'custom_form_id' => $form->id,
                'user_id' => auth()->id(),
                'data' => $submissionData,
            ]);
        } catch (\Throwable $e) {
            if ($sentKey !== null) {
                Cache::forget($sentKey);
            }

            throw $e;
        }

        // Fetch only the referenced entity records for email / display
        $entities = [];
        foreach ($form->fields as $field) {
            $selectedIds = array_filter((array) ($submissionData[$field->id] ?? []));
            if (empty($selectedIds)) {
                continue;
            }

            if ($field->type === 'groups') {
                $entities['groups'] = Group::whereIn('id', $selectedIds)->get()->keyBy('id');
            } elseif ($field->type === 'cities') {
                $entities['cities'] = City::whereIn('id', $selectedIds)->get()->keyBy('id');
            } elseif ($field->type === 'neighborhoods') {
                $entities['neighborhoods'] = Neighborhood::whereIn('id', $selectedIds)->get()->keyBy('id');
            } elseif ($field->type === 'committees') {
                $entities['committees'] = ServiceCommittee::whereIn('id', $selectedIds)->get()->keyBy('id');
            } elseif ($field->type === 'servicebodies') {
                $entities['servicebodies'] = ServiceBody::whereIn('id', $selectedIds)->get()->keyBy('id');
            }
        }

        // Parse and validate notification emails
        $rawEmails = $form->settings['emails'] ?? [];
        $recipientEmails = [];

        if (is_string($rawEmails)) {
            $parts = preg_split('/[\r\n,;،\s]+/', $rawEmails, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $part) {
                $trimmed = trim($part);
                if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                    $recipientEmails[] = $trimmed;
                }
            }
        } elseif (is_array($rawEmails)) {
            foreach ($rawEmails as $emailItem) {
                if (is_string($emailItem)) {
                    $parts = preg_split('/[\r\n,;،\s]+/', $emailItem, -1, PREG_SPLIT_NO_EMPTY);
                    foreach ($parts as $part) {
                        $trimmed = trim($part);
                        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                            $recipientEmails[] = $trimmed;
                        }
                    }
                }
            }
        }
        $recipientEmails = array_values(array_unique($recipientEmails));

        // Send submission notifications if configured
        if (! empty($recipientEmails)) {
            try {
                Mail::send(
                    'emails.form_submitted',
                    [
                        'form' => $form,
                        'submission' => $submission,
                        'entities' => $entities,
                    ],
                    function ($message) use ($recipientEmails, $form) {
                        $message->to($recipientEmails)
                            ->subject('New Submission for Form: '.$form->title);
                    }
                );
                Log::info("Form submission notification email successfully sent for Form [ID: {$form->id}, Title: {$form->title}] to: ".implode(', ', $recipientEmails));
            } catch (\Throwable $e) {
                Log::error("Failed to send form submission email for Form [ID: {$form->id}, Title: {$form->title}]: ".$e->getMessage(), [
                    'exception' => $e,
                    'recipients' => $recipientEmails,
                ]);
            }
        }

        return $this->toThanks($request, $form);
    }

    /**
     * Shown after sending. A page of its own, so refreshing it sends nothing.
     */
    public function thanks(Request $request, $slug)
    {
        $form = CustomForm::where('slug', $slug)->firstOrFail();
        $sentAt = $request->session()->get('forms_sent.'.$form->id);

        if ($sentAt === null) {
            return redirect()->route('forms.show.public', $slug);
        }

        return response()
            ->view('forms.thankyou', ['form' => $form, 'sentAt' => Carbon::createFromTimestamp($sentAt, config('app.timezone'))])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * A valid session token for a form that stayed open longer than the session.
     */
    public function token(): JsonResponse
    {
        return response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store');
    }

    private function toThanks(Request $request, CustomForm $form)
    {
        $request->session()->put('forms_sent.'.$form->id, now()->timestamp);

        return redirect()->route('forms.thanks.public', $form->slug);
    }

    /** Null for pages without a token, such as those opened before this was added. */
    private function sentKey(Request $request, CustomForm $form, array $answers): ?string
    {
        $token = $request->input('submission_token');

        return is_string($token) && $token !== ''
            ? 'form-sent:'.$form->id.':'.hash('sha256', $token.json_encode($answers))
            : null;
    }
}
