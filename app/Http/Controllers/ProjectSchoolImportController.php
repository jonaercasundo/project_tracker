<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class ProjectSchoolImportController extends Controller
{
    public function preview(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'school_ids' => ['required_without:file', 'nullable', 'string', 'max:20000'],
            'file' => ['required_without:school_ids', 'nullable', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        if ($request->hasFile('file')) {
            $sourceRows = $this->extractSchools($request->file('file')->getRealPath());
        } else {
            $ids = array_values(array_unique(preg_split('/[,;\s]+/u', trim($validated['school_ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []));
            if (count($ids) > 500) {
                return response()->json(['message' => 'Enter no more than 500 School IDs at a time.'], 422);
            }
            $sourceRows = array_map(fn (string $schoolId): array => ['School ID' => $schoolId], $ids);
        }

        if ($sourceRows === []) {
            return response()->json(['message' => 'No school rows with a School ID or school name were found.'], 422);
        }
        if (count($sourceRows) > 500) {
            return response()->json(['message' => 'The document contains more than 500 school rows. Upload a smaller list.'], 422);
        }

        $results = [];
        $seenSchoolIds = [];
        foreach ($sourceRows as $sourceRow) {
            $school = null;
            $schoolId = trim((string) ($sourceRow['School ID'] ?? ''));
            if ($schoolId !== '') {
                $school = School::query()->whereKey($schoolId)->first();
            }
            if ($school === null && trim((string) ($sourceRow['School Name'] ?? '')) !== '') {
                $matches = School::query()->where('school_name', trim((string) $sourceRow['School Name']))
                    ->when(! empty($sourceRow['Municipality']), fn ($query) => $query->where('municipality', trim((string) $sourceRow['Municipality'])))
                    ->when(! empty($sourceRow['Division']), fn ($query) => $query->where('division', trim((string) $sourceRow['Division'])))
                    ->when(! empty($sourceRow['Region']), fn ($query) => $query->where('region', trim((string) $sourceRow['Region'])))
                    ->limit(2)->get();
                if ($matches->count() === 1) {
                    $school = $matches->first();
                }
            }

            $status = match (true) {
                $school === null => 'not_found',
                isset($seenSchoolIds[$school->school_id]) => 'duplicate',
                (string) $school->project_id === (string) $project->project_id => 'already_added',
                $school->project_id !== null => 'assigned_elsewhere',
                default => 'matched',
            };
            if ($school !== null) {
                $seenSchoolIds[$school->school_id] = true;
            }
            $results[] = [
                'school_id' => $school?->school_id ?? $schoolId,
                'school_name' => $school?->school_name ?? ($sourceRow['School Name'] ?? ''),
                'municipality' => $school?->municipality ?? ($sourceRow['Municipality'] ?? ''),
                'division' => $school?->division ?? ($sourceRow['Division'] ?? ''),
                'region' => $school?->region ?? ($sourceRow['Region'] ?? ''),
                'status' => $status,
                'selectable' => $status === 'matched',
            ];
        }

        return response()->json(['schools' => $results]);
    }

    public function attach(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'school_ids' => ['required', 'array', 'min:1', 'max:500'],
            'school_ids.*' => ['required', 'string', 'max:255', 'distinct'],
        ]);

        $alreadyAdded = DB::table('school')->whereIn('school_id', $validated['school_ids'])
            ->where('project_id', $project->project_id)->count();
        $updated = DB::table('school')->whereIn('school_id', $validated['school_ids'])
            ->whereNull('project_id')->update(['project_id' => $project->project_id]);

        return response()->json(['added' => $updated, 'already_added' => $alreadyAdded]);
    }

    /** @return list<array<string, mixed>> */
    private function extractSchools(string $pdfPath): array
    {
        $python = PHP_OS_FAMILY === 'Windows' ? base_path('venv\\Scripts\\python.exe') : base_path('venv/bin/python');
        $script = base_path(PHP_OS_FAMILY === 'Windows' ? 'python\\extract_pdf.py' : 'python/extract_pdf.py');
        $process = new Process([$python, $script, $pdfPath]);
        $process->setTimeout(600);
        $process->setIdleTimeout(600);
        $process->run();

        if (! $process->isSuccessful()) {
            report(new \RuntimeException('School PDF extraction failed.'));
            abort(422, 'The PDF could not be read. Upload a searchable or scanned school list and try again.');
        }

        $output = json_decode($process->getOutput(), true);
        if (! is_array($output) || ($output['status'] ?? null) !== 'success' || ! is_array($output['schools'] ?? null)) {
            abort(422, 'The PDF did not contain a readable school list.');
        }

        return $output['schools'];
    }
}
