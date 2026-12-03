<?php

namespace App\Http\Controllers;

use App\Jobs\DialCampaignJob;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CampaignController extends Controller
{
    public const E164 = '/^\+[1-9]\d{7,14}$/';

    public function index(Request $request)
    {
        $query = Campaign::with(['organization:id,name', 'agent:id,name']);
        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->integer('organization_id'));
        }
        if ($request->filled('agent_id')) {
            $query->where('agent_id', $request->integer('agent_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $query->orderByDesc('created_at')->paginate($request->integer('per_page', 15));
    }

    public function show(Campaign $campaign)
    {
        $campaign->load(['organization:id,name', 'agent:id,name']);
        $contacts = $campaign->contacts()->orderBy('id')->paginate(25);

        return response()->json([
            'campaign' => $campaign,
            'progress' => $campaign->progress(),
            'contacts' => $contacts,
        ]);
    }

    /** Live progress counts only — polled by the frontend. */
    public function progress(Campaign $campaign)
    {
        return response()->json([
            'campaign_id' => $campaign->id,
            'status' => $campaign->status,
            'progress' => $campaign->progress(),
        ]);
    }

    /**
     * POST /api/campaigns (multipart) — name, organization_id, agent_id,
     * outbound_number, concurrency_limit, file (.csv; .xlsx accepted only if
     * PhpSpreadsheet is installed, otherwise 422 with a clear message).
     * Validates E.164, de-duplicates inside the file, caps at 5000 contacts,
     * blocks numbers already in another active/paused campaign of the same
     * organization, and enforces one active/paused campaign per agent.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'organization_id' => 'required|exists:organizations,id',
            'agent_id' => 'required|exists:agents,id',
            'outbound_number' => ['required', 'string', 'regex:' . self::E164],
            'concurrency_limit' => 'nullable|integer|min:1|max:20',
            'file' => 'required|file|mimes:csv,txt,xlsx|max:10240',
        ]);

        // One active/paused campaign per agent.
        $busy = Campaign::where('agent_id', $data['agent_id'])
            ->whereIn('status', ['active', 'paused'])->exists();
        if ($busy) {
            return response()->json(['message' => 'This agent already has an active or paused campaign'], 422);
        }

        $parsed = $this->parseContactsFile($request->file('file'));
        if (isset($parsed['error'])) {
            return response()->json(['message' => $parsed['error']], 422);
        }
        [$rows, $errors] = [$parsed['rows'], $parsed['errors']];

        if (count($rows) > Campaign::MAX_CONTACTS) {
            return response()->json([
                'message' => 'Contact list exceeds the cap of ' . Campaign::MAX_CONTACTS . ' contacts',
                'count' => count($rows),
            ], 422);
        }
        if (empty($rows)) {
            return response()->json(['message' => 'No valid contacts found in the file', 'errors' => $errors], 422);
        }

        // Block numbers already in another active/paused campaign of same org.
        $blocked = CampaignContact::whereHas('campaign', fn ($q) => $q
                ->where('organization_id', $data['organization_id'])
                ->whereIn('status', ['active', 'paused']))
            ->whereIn('phone', array_column($rows, 'phone'))
            ->whereNotIn('status', ['cancelled'])
            ->distinct()->pluck('phone')->all();
        if ($blocked) {
            return response()->json([
                'message' => 'Some numbers are already in another active campaign of this organization',
                'blocked_numbers' => $blocked,
            ], 422);
        }

        $campaign = DB::transaction(function () use ($data, $rows) {
            $campaign = Campaign::create([
                'organization_id' => $data['organization_id'],
                'agent_id' => $data['agent_id'],
                'name' => $data['name'],
                'outbound_number' => $data['outbound_number'],
                'status' => 'active',
                'concurrency_limit' => $data['concurrency_limit'] ?? 5,
                'total_contacts' => count($rows),
            ]);
            foreach (array_chunk($rows, 500) as $chunk) {
                $now = now();
                CampaignContact::insert(array_map(fn ($r) => [
                    'campaign_id' => $campaign->id, 'phone' => $r['phone'],
                    'name' => $r['name'], 'context' => json_encode($r['context']),
                    'custom_fields' => json_encode($r['custom_fields']),
                    'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            return $campaign;
        });

        AuditLog::record($request->user(), 'campaign.created', $campaign, ['contacts' => count($rows)]);
        DialCampaignJob::dispatch($campaign->id);

        return response()->json([
            'campaign' => $campaign->load(['organization:id,name', 'agent:id,name']),
            'imported' => count($rows),
            'rejected_rows' => $errors,
        ], 201);
    }

    /**
     * Parse CSV (native) or XLSX (PhpSpreadsheet, if installed).
     * Expected header: phone,name,context[, any custom columns...]
     * @return array{rows: array, errors: array}|array{error: string}
     */
    private function parseContactsFile($file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $rows = [];
        $errors = [];
        $seen = [];

        if ($ext === 'xlsx') {
            if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
                return ['error' => 'XLSX support needs PhpSpreadsheet (not installed). Please upload a .csv file instead.'];
            }
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getPathname())->getActiveSheet();
            $data = $sheet->toArray(null, true, true, false);
            $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($data) ?? []);
            foreach ($data as $i => $line) {
                $this->parseRow(array_combine($header, $line) ?: [], $i + 2, $rows, $errors, $seen);
            }

            return ['rows' => $rows, 'errors' => $errors];
        }

        $handle = fopen($file->getPathname(), 'r');
        $header = fgetcsv($handle);
        if (! $header) {
            return ['error' => 'Empty CSV file'];
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        $lineNo = 1;
        while (($line = fgetcsv($handle)) !== false) {
            $lineNo++;
            if (count($line) === 1 && trim($line[0]) === '') {
                continue;
            }
            $this->parseRow(array_combine($header, $line) ?: [], $lineNo, $rows, $errors, $seen);
        }
        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors];
    }

    private function parseRow(array $row, int $lineNo, array &$rows, array &$errors, array &$seen): void
    {
        $phone = trim((string) ($row['phone'] ?? ''));
        if (! preg_match(self::E164, $phone)) {
            $errors[] = ['row' => $lineNo, 'phone' => $phone, 'reason' => 'Invalid E.164 phone number'];
            return;
        }
        if (isset($seen[$phone])) {
            $errors[] = ['row' => $lineNo, 'phone' => $phone, 'reason' => 'Duplicate number in file'];
            return;
        }
        $seen[$phone] = true;
        $context = $row['context'] ?? null;
        $custom = $row;
        unset($custom['phone'], $custom['name'], $custom['context']);
        $rows[] = [
            'phone' => $phone,
            'name' => trim((string) ($row['name'] ?? '')) ?: null,
            'context' => $context ? ['context' => $context] : null,
            'custom_fields' => $custom ?: null,
        ];
    }

    /** POST /api/campaigns/{id}/pause — stops picking up new contacts. */
    public function pause(Request $request, Campaign $campaign)
    {
        if ($campaign->status !== 'active') {
            return response()->json(['message' => 'Only an active campaign can be paused'], 422);
        }
        $campaign->update(['status' => 'paused']);
        AuditLog::record($request->user(), 'campaign.paused', $campaign);

        return response()->json($campaign);
    }

    /** POST /api/campaigns/{id}/resume — back to active, job re-dispatched. */
    public function resume(Request $request, Campaign $campaign)
    {
        if ($campaign->status !== 'paused') {
            return response()->json(['message' => 'Only a paused campaign can be resumed'], 422);
        }
        // Still only one active campaign per agent.
        $busy = Campaign::where('agent_id', $campaign->agent_id)
            ->whereIn('status', ['active'])->where('id', '!=', $campaign->id)->exists();
        if ($busy) {
            return response()->json(['message' => 'This agent already has another active campaign'], 422);
        }
        $campaign->update(['status' => 'active']);
        AuditLog::record($request->user(), 'campaign.resumed', $campaign);
        DialCampaignJob::dispatch($campaign->id);

        return response()->json($campaign);
    }

    /** POST /api/campaigns/{id}/stop — remaining pending contacts cancelled. */
    public function stop(Request $request, Campaign $campaign)
    {
        if (in_array($campaign->status, ['stopped', 'completed'], true)) {
            return response()->json(['message' => 'Campaign already ' . $campaign->status], 422);
        }
        DB::transaction(function () use ($campaign) {
            $campaign->contacts()->where('status', 'pending')->update(['status' => 'cancelled']);
            $campaign->update(['status' => 'stopped']);
        });
        AuditLog::record($request->user(), 'campaign.stopped', $campaign);

        return response()->json($campaign->fresh());
    }

    /** GET /api/campaigns/{id}/report — per-campaign CSV report. */
    public function report(Campaign $campaign)
    {
        $filename = 'campaign-' . $campaign->id . '-report.csv';
        $headers = ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"{$filename}\""];

        return response()->stream(function () use ($campaign) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['phone', 'name', 'status', 'attempts', 'duration_seconds', 'created_at']);
            $campaign->contacts()->orderBy('id')->chunk(500, function ($contacts) use ($out) {
                foreach ($contacts as $c) {
                    fputcsv($out, [$c->phone, $c->name, $c->status, $c->attempts, $c->duration_seconds, $c->created_at]);
                }
            });
            fclose($out);
        }, 200, $headers);
    }
}
