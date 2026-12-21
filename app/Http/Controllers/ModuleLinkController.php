<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\TrainingModule;
use App\Models\MasterDocument;
use Illuminate\Support\Facades\DB;

class ModuleLinkController extends Controller
{
    public function showLinkPage($moduleId)
    {
        $module = TrainingModule::with('documents')->findOrFail($moduleId);

        $isAnnual = (string) $module->is_anuual === '1';
        $subdepartmentIds = array_values(array_filter($module->subdepartment_id ?? []));
        $hasDeptAndSubdept = !empty($module->department_id) && !empty($subdepartmentIds);


        $allDocsQuery = MasterDocument::withCount('questions');
        if ($isAnnual) {
            $allDocsQuery = $allDocsQuery->whereRaw('1 = 0');

            if ($hasDeptAndSubdept) {
                $allDocsQuery = MasterDocument::withCount('questions')
                    ->where('department_id', $module->department_id)
                    ->whereIn('subdepartment_id', $subdepartmentIds)
                    ->whereNotNull('reviewed_at');
            }
        }


        if ($isAnnual && $hasDeptAndSubdept) {
            $matchingDocs = (clone $allDocsQuery)
                ->whereNotNull('reviewed_at')
                ->whereHas('questions')
                ->get();

            $syncData = [];
            foreach ($matchingDocs as $doc) {

                $syncData[$doc->id] = ['question_quota' => 1];
            }

            if (!empty($syncData)) {
                $module->documents()->syncWithoutDetaching($syncData);
                $module->load('documents');
            }
        }

        $allDocs = $allDocsQuery->get();
        $backUrl = $this->resolveModuleBackUrl(
            'modules.link_docs_back_url',
            route('admin.modules.linkDocs', $moduleId),
            route('trainings.index')
        );

        return view('trainings.link_docs', compact('module', 'allDocs', 'backUrl'));
    }


    public function saveLinks(Request $request, $moduleId)
    {
        $validated = $request->validate([
            'passing_percentage' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $module = TrainingModule::findOrFail($moduleId);

        $module->passing_percentage = $validated['passing_percentage'];
        $module->save();

        $syncData = [];

        if ($request->has('docs')) {
            foreach ($request->docs as $docId => $data) {
                // Only add to the exam if the 'Select' checkbox was checked
                if (isset($data['selected'])) {
                    $syncData[$docId] = [
                        'question_quota' => $data['quota'] ?? 0
                    ];
                }
            }
        }

        // sync() removes unchecked docs and updates/adds checked ones
        $module->documents()->sync($syncData);

        return redirect()->route('trainings.index')->with('success', 'Exam configuration saved successfully!');
    }

    private function resolveModuleBackUrl(string $sessionKey, string $currentUrl, string $fallbackUrl): string
    {
        $previousUrl = url()->previous();

        if (!empty($previousUrl) && $previousUrl !== $currentUrl) {
            session([$sessionKey => $previousUrl]);

            return $previousUrl;
        }

        $storedBackUrl = session($sessionKey);

        if (!empty($storedBackUrl) && $storedBackUrl !== $currentUrl) {
            return $storedBackUrl;
        }

        return $fallbackUrl;
    }

    /**
     * Optional: API/Helper to check total questions for a module
     */
    public function getModuleSummary($moduleId)
    {
        $module = TrainingModule::with('documents')->findOrFail($moduleId);
        $totalQuestions = $module->documents->sum('pivot.question_quota');

        return response()->json([
            'module_name' => $module->name,
            'total_exam_questions' => $totalQuestions,
            'linked_docs_count' => $module->documents->count()
        ]);
    }
}
