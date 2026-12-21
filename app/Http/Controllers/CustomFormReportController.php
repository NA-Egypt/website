<?php

namespace App\Http\Controllers;

use App\Models\CustomForm;
use App\Models\CustomFormSubmission;
use App\Services\CustomForms\CustomFormReport;
use App\Services\MpdfService;

/**
 * A form's results: the report page with charts, and PDF/CSV exports.
 */
class CustomFormReportController extends Controller
{
    public function showReport(CustomForm $form, CustomFormReport $report)
    {
        abort_unless($form->canBeManagedBy(auth()->user()), 403, 'Unauthorized access to this form.');
        $form->load('fields');
        $submissions = $form->submissions()->with('user')->latest()->get();

        $chartData = $report->chartData($form, $submissions);

        return view('forms.report', compact('form', 'submissions', 'chartData'));
    }

    public function exportPdf(CustomForm $form)
    {
        abort_unless($form->canBeManagedBy(auth()->user()), 403, 'Unauthorized access to this form.');
        $form->load(['fields', 'submissions.user']);

        $mpdf = MpdfService::create();

        $html = view('forms.report_pdf', compact('form'))->render();
        $mpdf->WriteHTML($html);

        $filename = "form_{$form->id}_report.pdf";

        return response($mpdf->Output($filename, 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    public function exportSubmissionPdf(CustomForm $form, CustomFormSubmission $submission)
    {
        abort_unless($form->canBeManagedBy(auth()->user()), 403, 'Unauthorized access to this form.');
        if ($submission->custom_form_id !== $form->id) {
            abort(404);
        }
        $form->load('fields');

        $mpdf = MpdfService::create();
        $html = view('forms.submission_pdf', compact('form', 'submission'))->render();
        $mpdf->WriteHTML($html);

        $cleanTitle = preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $form->title);
        $cleanTitle = trim($cleanTitle, '_');
        $filename = "{$cleanTitle}_Response_{$submission->id}.pdf";

        return response($mpdf->Output($filename, 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    public function exportSubmissionCsv(CustomForm $form, CustomFormSubmission $submission, CustomFormReport $report)
    {
        abort_unless($form->canBeManagedBy(auth()->user()), 403, 'Unauthorized access to this form.');
        if ($submission->custom_form_id !== $form->id) {
            abort(404);
        }
        $form->load('fields');

        $cleanTitle = preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $form->title);
        $cleanTitle = trim($cleanTitle, '_');
        $filename = "{$cleanTitle}_Response_{$submission->id}.csv";

        $headers = [
            'Content-type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($form, $submission, $report) {
            $file = fopen('php://output', 'w');
            // Write UTF-8 BOM for Excel Arabic / Multilingual compatibility
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // 2-Column Header
            fputcsv($file, [
                __('messages.Question / Field'),
                __('messages.Response / Answer'),
            ]);

            // Metadata Rows
            fputcsv($file, [__('messages.Submission ID'), '#'.$submission->id]);
            fputcsv($file, [__('messages.Submitted At'), $submission->created_at->format('Y-m-d H:i:s')]);
            fputcsv($file, [__('messages.Submitted By'), $submission->user ? $submission->user->name : __('messages.Guest')]);

            // Fields Rows
            foreach ($form->fields as $field) {
                if ($field->type === 'section_header') {
                    fputcsv($file, ['--- '.$field->label.' ---', '']);

                    continue;
                }
                if ($field->type === 'static_text') {
                    continue;
                }

                fputcsv($file, [$field->label, $report->answerText($field, $submission->data[$field->id] ?? null, '-')]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportCsv(CustomForm $form, CustomFormReport $report)
    {
        abort_unless($form->canBeManagedBy(auth()->user()), 403, 'Unauthorized access to this form.');
        $form->load(['fields', 'submissions.user']);

        $headers = [
            'Content-type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=form_{$form->id}_submissions.csv",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($form, $report) {
            $file = fopen('php://output', 'w');
            // Write UTF-8 BOM for Excel Arabic / Multilingual compatibility
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // CSV Header row
            $header = [
                __('messages.Submission ID'),
                __('messages.Submitted At'),
                __('messages.Submitted By'),
            ];
            foreach ($form->fields as $field) {
                if (in_array($field->type, ['section_header', 'static_text'])) {
                    continue;
                }
                $header[] = $field->label;
            }
            fputcsv($file, $header);

            // CSV Data rows
            foreach ($form->submissions as $submission) {
                $row = [
                    $submission->id,
                    $submission->created_at->format('Y-m-d H:i:s'),
                    $submission->user ? $submission->user->name : __('messages.Guest'),
                ];
                foreach ($form->fields as $field) {
                    if (in_array($field->type, ['section_header', 'static_text'])) {
                        continue;
                    }
                    $row[] = $report->answerText($field, $submission->data[$field->id] ?? null, '');
                }
                fputcsv($file, $row);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
