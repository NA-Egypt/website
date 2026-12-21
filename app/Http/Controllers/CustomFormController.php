<?php

namespace App\Http\Controllers;

use App\Exceptions\UserFacingException;
use App\Models\CustomForm;
use App\Services\CustomForms\CustomFormEditor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CustomFormController extends Controller
{
    // Route middleware handled in routes/web.php

    private function checkAccess(CustomForm $form): void
    {
        abort_unless($form->canBeManagedBy(auth()->user()), 403, 'Unauthorized access to this form.');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        if ($user->hasRole('super admin') || $user->hasRole('rsc')) {
            $allForms = CustomForm::with('submissions')->orderBy('created_at', 'desc')->get();
        } else {
            $allForms = CustomForm::with('submissions')
                ->where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->get();
        }

        $activeCount = $allForms->where('status', '!=', 'archived')->count();
        $archivedCount = $allForms->where('status', '===', 'archived')->count();
        $totalCount = $allForms->count();

        $filter = $request->query('tab', 'active');
        if ($filter === 'archived') {
            $forms = $allForms->where('status', '===', 'archived');
        } elseif ($filter === 'all') {
            $forms = $allForms;
        } else {
            $forms = $allForms->where('status', '!=', 'archived');
        }

        return view('forms.index', compact('forms', 'filter', 'activeCount', 'archivedCount', 'totalCount'));
    }

    public function create()
    {
        return view('forms.create');
    }

    public function store(Request $request, CustomFormEditor $editor)
    {
        $request->validate(CustomFormEditor::rules());

        $form = CustomForm::create([
            'title' => $request->title,
            'type' => $request->type,
            'status' => $request->status,
            'user_id' => auth()->id(),
            'slug' => Str::random(12),
            'settings' => $editor->settings($request->input('settings', [])),
        ]);

        $editor->syncFields($form, $request->input('fields', []));

        return redirect()->route('forms.index')->with('success', __('messages.form_created_success'));
    }

    public function edit(CustomForm $form)
    {
        $this->checkAccess($form);
        $form->load('fields');
        $isArchived = $form->isArchived();

        return view('forms.edit', compact('form', 'isArchived'));
    }

    public function update(Request $request, CustomForm $form, CustomFormEditor $editor)
    {
        $this->checkAccess($form);

        if ($form->isArchived() && $request->input('status') === 'archived') {
            return back()->with('error', __('messages.form_archived_locked'));
        }

        $request->validate(CustomFormEditor::rules());

        $form->update([
            'title' => $request->title,
            'type' => $request->type,
            'status' => $request->status,
            'settings' => $editor->settings($request->input('settings', [])),
        ]);

        // Fields keep their IDs so existing submissions stay matched.
        $editor->syncFields($form, $request->input('fields', []));

        return redirect()->route('forms.index')->with('success', __('messages.form_updated_success'));
    }

    public function destroy(CustomForm $form)
    {
        $this->checkAccess($form);
        $form->delete();

        return redirect()->route('forms.index')
            ->with('success', __('messages.form_deleted_success'))
            ->with('undo_url', route('forms.restore', $form->id));
    }

    public function restore($id)
    {
        $form = CustomForm::withTrashed()->findOrFail($id);
        $this->checkAccess($form);

        try {
            $form->restore();
        } catch (UserFacingException $e) {
            return redirect()->route('forms.index')->with('error', $e->getMessage());
        }

        return redirect()->route('forms.index')->with('success', __('messages.flash.undo.restored_success'));
    }

    public function toggleStatus(CustomForm $form)
    {
        $this->checkAccess($form);
        if ($form->isArchived()) {
            $form->status = 'published';
        } else {
            $form->status = $form->status === 'published' ? 'unpublished' : 'published';
        }
        $form->save();

        return back()->with('success', __('messages.form_status_updated'));
    }

    public function archive(CustomForm $form)
    {
        $this->checkAccess($form);
        $form->status = 'archived';
        $form->save();

        return back()->with('success', __('messages.form_archived_success'));
    }

    public function unarchive(CustomForm $form)
    {
        $this->checkAccess($form);
        $form->status = 'unpublished';
        $form->save();

        return back()->with('success', __('messages.form_unarchived_success'));
    }

    public function duplicate(CustomForm $form)
    {
        $this->checkAccess($form);

        // Copy form details
        $newForm = $form->replicate();
        $newForm->title = 'Copy of '.$form->title;
        $newForm->slug = Str::random(12);
        $newForm->views = 0;
        $newForm->status = 'draft';
        $newForm->created_at = now();
        $newForm->updated_at = now();
        $newForm->save();

        // Copy form fields
        foreach ($form->fields as $field) {
            $newField = $field->replicate();
            $newField->custom_form_id = $newForm->id;
            $newField->save();
        }

        return redirect()->route('forms.index')->with('success', __('messages.form_duplicated_success'));
    }

    public function resetSubmissions(CustomForm $form)
    {
        $this->checkAccess($form);
        $form->submissions()->delete();
        $form->views = 0;
        $form->save();

        return redirect()->route('forms.index')->with('success', __('messages.form_reset_success'));
    }
}
