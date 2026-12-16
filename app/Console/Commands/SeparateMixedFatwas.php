<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\FatwaIntegrityRestorationService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SeparateMixedFatwas extends Command
{
    protected $signature = 'fatwa:separate-mixed
                            {--apply : Write to the database. Without it the command only shows what it would do}
                            {--admin=1 : ID of the administrator the change is recorded under}';

    protected $description = 'Give every old fatwa that shares its number with a 2025 question a number of its own, outside the public archive';

    /**
     * Findings from reading the 57 pairs, shown to the administrator in the waiting list.
     * "doubt": the pair itself is uncertain. "note": a similar fatwa exists.
     */
    private const NOTES = [
        'Q0010' => ['note' => 'ഇതേ ചോദ്യവും ഉത്തരവും Q0005-ൽ ഇപ്പോൾ തന്നെ പ്രസിദ്ധീകരിച്ചിട്ടുണ്ട്. രണ്ടും വേണോ എന്ന് നോക്കുക.'],
        'Q0019' => ['note' => 'പഴയ Q0051-ലെ ചോദ്യവും ഉത്തരവും ഇതുതന്നെയാണ്. ഒന്ന് മാത്രം പ്രസിദ്ധീകരിച്ചാൽ മതിയാകും.'],
        'Q0022' => ['doubt' => 'ചോദ്യം ഷെയർ ബിസിനസിനെപ്പറ്റി പൊതുവായാണ്; ഉത്തരം ഒരു പ്രത്യേക കമ്പനിയുടെ സ്കീമിനെപ്പറ്റിയും. ഈ ഉത്തരം Q0003-ലെ ചോദ്യത്തിന്റേതാണെന്ന് തോന്നുന്നു. മുഫ്തി പരിശോധിക്കാതെ പ്രസിദ്ധീകരിക്കരുത്.'],
        'Q0023' => ['note' => 'ഇതേ ഉത്തരം Q0326-ൽ ഏകദേശം സമാനമായ ചോദ്യത്തിന് പ്രസിദ്ധീകരിച്ചിട്ടുണ്ട്.'],
        'Q0024' => ['note' => 'പഴയ Q0025-ലും ഇതേ ചോദ്യവും സമാനമായ ഉത്തരവുമാണ്. ഒന്ന് മാത്രം മതിയാകും.'],
        'Q0025' => ['note' => 'പഴയ Q0024-ലും ഇതേ ചോദ്യവും സമാനമായ ഉത്തരവുമാണ്. ഒന്ന് മാത്രം മതിയാകും.'],
        'Q0049' => ['note' => 'പഴയ Q0050-ലും ഇതേ ഉത്തരമാണ്.'],
        'Q0050' => ['note' => 'പഴയ Q0049-ലും ഇതേ ഉത്തരമാണ്.'],
        'Q0051' => ['note' => 'പഴയ Q0019-ലെ ചോദ്യവും ഉത്തരവും ഇതുതന്നെയാണ്. ഒന്ന് മാത്രം പ്രസിദ്ധീകരിച്ചാൽ മതിയാകും.'],
        'Q0053' => ['note' => 'ഇതേ ചോദ്യം Q0517-ൽ ഉത്തരമില്ലാതെ പെൻഡിങ്ങിലുണ്ട്.'],
        'Q0065' => ['note' => 'ഇതേ ഉത്തരം Q0058-ൽ (മുഫ്തിയെ ഏൽപ്പിച്ച നിലയിൽ) ഉണ്ട്; സമാനമായ ചോദ്യം Q0004-ൽ പ്രസിദ്ധീകരിച്ചിട്ടുമുണ്ട്.'],
        'Q0066' => ['note' => 'ഇതേ ചോദ്യവും സമാനമായ ഉത്തരവും Q0020-ൽ പ്രസിദ്ധീകരിച്ചിട്ടുണ്ട്.'],
        'Q0083' => ['note' => 'പഴയ Q0088-ലും ഏകദേശം ഇതേ ഉത്തരമാണ്.'],
        'Q0088' => ['note' => 'പഴയ Q0083-ലും ഏകദേശം ഇതേ ഉത്തരമാണ്.'],
    ];

    public function handle(FatwaIntegrityRestorationService $service): int
    {
        $admin = User::with('role')->find($this->option('admin'));
        if (!$admin || !$admin->hasRole('admin')) {
            $this->error('The --admin user is not an administrator.');
            return self::FAILURE;
        }

        $plan = $service->planSeparation();

        $this->table(
            ['Number', 'Record', '2025 question (stays, pending)', 'Old fatwa (new number)', 'References'],
            array_map(fn ($item) => [
                $item['record']->question_id,
                '#' . $item['record']->id . ($item['record']->is_public ? '' : ' (private)'),
                Str::limit(strip_tags($item['record']->title ?: $item['record']->body), 45),
                Str::limit(strip_tags($item['old']['title']), 45),
                $item['record']->references->count(),
            ], $plan['ready'])
        );

        foreach ($plan['skipped'] as $qid => $why) {
            $this->warn("{$qid} skipped: {$why}");
        }

        $this->info(count($plan['ready']) . ' to separate, ' . count($plan['skipped']) . ' skipped.');

        if (!$this->option('apply')) {
            $this->info('Nothing was written. Run again with --apply to write.');
            return self::SUCCESS;
        }

        $done = 0;
        foreach ($plan['ready'] as $item) {
            $qid = $item['record']->question_id;
            try {
                $fatwa = $service->separateMixedRecord($item['record']->id, $item['old'], $admin->id, self::NOTES[$qid] ?? []);
                $this->line("{$qid} -> {$fatwa->question_id} (#{$fatwa->id})");
                $done++;
            } catch (\Throwable $e) {
                // Each record is its own transaction, so a failed one is unchanged and the next run picks it up
                $this->error("{$qid} failed, nothing changed: " . Str::limit($e->getMessage(), 200));
            }
        }

        $this->info("{$done} separated.");

        return $done === count($plan['ready']) ? self::SUCCESS : self::FAILURE;
    }
}
