<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesCourseAccess;
use App\Http\Controllers\Controller;
use App\Models\ChecklistItem;
use App\Models\Course;
use App\Models\LegalParameter;
use App\Models\LegalRegionRate;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\ProvinceGuide;
use App\Models\User;
use App\Support\Course\CourseTables;
use App\Support\Course\LessonResources;
use App\Support\Markdown;
use App\Support\Protection\ContentFingerprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The 3D world of the course (config/course_world.php).
 *
 * overview(): what stands on the plot after each module and which modules
 * have their script, for any student of the course: geometry, and each
 * module's phase as the introduction names it («Las 12 fases»: its short name
 * and what comes out of it), the introduction being open to every student.
 * No lesson text, so a student sees the whole promotion grow, including the
 * modules they have not bought.
 *
 * module(): a module's script, step after step: the lesson's own words, the
 * papers, taxes (at the rates in force, ITP and AJD those of the student's
 * region), the checklist items with the student's ticks, the place the camera
 * flies to and what gets built; at an institution, the module's «Dónde ir»
 * row (each cell with the heading its column has in that module's table) and
 * the student's own office (Anexo A), the websites the lesson names, its
 * «Errores típicos». What gets built goes out as the script writes it: a
 * piece, or a piece and where its film stops (`site.facade.2@0.72`), with the
 * step's view of it (`cutaway`, the X-ray; `plan`, a floor opened from
 * above). With the steps, the module's `terms`: the course's own words for
 * what the works name while they are shown, by the engine's key. Behind the
 * module's gate and metered, like the lesson's text; the course's words carry
 * the reader's fingerprint.
 *
 * track(): a second sequence of a module (`tracks`): the same lessons, in the
 * same words, shown on other works of the town («La obra del Banco», Module 6
 * on the bank's tower). The same answer as module(), step for step, with
 * where the camera stands for each (`view`) and the floor a plan opens
 * (`level`); the course's plot stays as the module found it. Behind the same
 * gate, ownership of the module, and metered the same; the overview names a
 * module's tracks by key, place and number of steps only.
 */
class CourseWorldController extends Controller
{
    use AuthorizesCourseAccess;

    /** Legal parameters a step can name by code. */
    private const PARAMETERS = [
        'iva_general' => 'IVA_GENERAL',
        'iva_reducido' => 'IVA_REDUCIDO',
        'ajd_prestamo' => 'AJD_PRESTAMO',
        'ips' => 'IPS',
        'interes_legal' => 'INTERES_LEGAL',
    ];

    public function overview(Request $request, Course $course): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeCourseAccess($user, $course);
        $accessible = $user->isAdmin() ? $course->modules()->pluck('id') : $user->accessibleModuleIds($course);
        $config = config('course_world');
        $phases = CourseTables::phases($course);

        // The town is the package's: each module's script, ending and phase are those of its number there.
        $modules = $course->modules()->where('kind', '!=', Module::KIND_FINANCIALS)->whereNotNull('number')->orderBy('order')->get()
            ->map(fn (Module $module) => [
                'id' => $module->id,
                'order' => $module->order,
                'number' => $module->number,
                'title' => $module->localizedTitle(),
                'is_locked' => ! $accessible->contains($module->id),
                'end' => $config['modules'][$module->number]['end'] ?? [],
                'dusk' => (float) ($config['modules'][$module->number]['dusk'] ?? 0),
                'steps' => count($config['steps'][$module->number] ?? []),
                // Its other sequences: which works they are on and how long, never a word of them.
                'tracks' => collect($config['tracks'] ?? [])->filter(fn (array $track) => $track['module'] === $module->number)
                    ->map(fn (array $track, string $key) => ['key' => $key, 'place' => $track['place'], 'steps' => count($track['steps'])])->values(),
                'phase' => $phases[$module->number] ?? null,
            ]);

        return response()->json(['data' => [
            'start' => $config['start'],
            'modules' => $modules->values(),
        ]]);
    }

    public function module(Request $request, Course $course, Module $module): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($module->course_id !== $course->id, 404);
        $this->authorizeModuleAccess($user, $module);

        $script = $module->number === null ? [] : (config('course_world.steps')[$module->number] ?? []);
        abort_if($script === [], 404);

        return $this->script($user, $course, $module, $script, null);
    }

    public function track(Request $request, Course $course, Module $module, string $track): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($module->course_id !== $course->id, 404);
        // The module's gate first: who does not own the module learns nothing of its tracks here.
        $this->authorizeModuleAccess($user, $module);

        $entry = config('course_world.tracks', [])[$track] ?? null;
        abort_if($entry === null || $module->number === null || $entry['module'] !== $module->number, 404);

        return $this->script($user, $course, $module, $entry['steps'], ['key' => $track, ...$entry]);
    }

    /**
     * A script as it goes out: the module's own, or one of its tracks'.
     *
     * @param  list<array<string, mixed>>  $script
     * @param  array{key: string, place: string, views: array{start: string, end: string}, start: list<string>, end: list<string>}|null  $track
     */
    private function script(User $user, Course $course, Module $module, array $script, ?array $track): JsonResponse
    {
        $config = config('course_world');
        // A step names its lesson by its number in the package.
        $lessons = $module->lessons()->whereNotNull('number')->get()->keyBy('number');
        $items = ChecklistItem::query()->where('module_id', $module->id)->orderBy('order')->get()->values();
        $checked = $user->checkedChecklistItems()->where('checklist_items.module_id', $module->id)->pluck('checklist_items.id')->all();
        $parameters = LegalParameter::query()->pluck('value', 'code');
        $region = $this->region($user);
        // The phase before this one in the package, where the plot was left. `max`, not a descending
        // order: the relation is already ordered by `order`, upwards.
        $previous = $course->modules()->where('kind', '!=', Module::KIND_FINANCIALS)->where('number', '<', $module->number)->max('number');
        $where = CourseTables::whereToGo($module);
        $offices = $user->province_id === null ? null
            : ProvinceGuide::query()->where('province_id', $user->province_id)->first()?->phaseRows($module->number);
        $stamp = fn (?string $html) => ContentFingerprint::stamp($html, $user);

        $steps = [];
        foreach ($script as $i => $step) {
            $lesson = $lessons[$step['lesson']] ?? null;
            $steps[] = [
                'key' => "{$module->number}.".($track === null ? '' : "{$track['key']}.").($i + 1),
                'lesson' => $lesson === null ? null : [
                    'id' => $lesson->id,
                    'number' => $step['lesson'],
                    'title' => $lesson->localizedTitle(),
                    'has_video' => $lesson->videoFor(app()->getLocale()) !== null,
                ],
                'title' => $step['title'],
                'quote_html' => ContentFingerprint::stamp(Markdown::toHtml(self::readable($step['quote']), glossary: true), $user),
                'place' => $step['place'],
                'documents' => $step['documents'] ?? [],
                'people' => $step['people'] ?? [],
                'figures' => $step['figures'] ?? [],
                'plazo' => $step['plazo'] ?? null,
                'quote_rows' => $this->quoteRows($step, $user),
                // A column the module's table does not have is null, cell and heading.
                'where' => array_values(array_filter(array_map(fn (int $row) => isset($where[$row]) ? [
                    'institution_html' => self::cell($where[$row]['institution'], $user),
                    'ask_html' => self::cell($where[$row]['ask'], $user),
                    'ask_label' => $where[$row]['labels']['ask'],
                    'get_html' => self::cell($where[$row]['get'], $user),
                    'get_label' => $where[$row]['labels']['get'],
                    'plazo_html' => self::cell($where[$row]['plazo'], $user),
                    'plazo_label' => $where[$row]['labels']['plazo'],
                ] : null, $step['where'] ?? []))),
                // The student's own offices (Anexo A); null when they have not said their province.
                'offices' => ($step['offices'] ?? []) === [] ? [] : ($offices === null ? null : array_values(array_filter(array_map(
                    fn (int $row) => isset($offices[$row - 1]) ? ['name' => (string) $offices[$row - 1][0], 'purpose' => (string) ($offices[$row - 1][1] ?? '')] : null,
                    $step['offices'],
                )))),
                'links' => $this->links($lesson, $step['links'] ?? []),
                'warning_html' => isset($step['warning']) ? $stamp(Markdown::toHtml($step['warning'])) : null,
                'taxes' => array_map(fn (array $tax) => $this->tax($tax, $parameters->all(), $region), $step['taxes'] ?? []),
                'checklist' => array_values(array_filter(array_map(function (int $order) use ($items, $checked) {
                    $item = $items[$order - 1] ?? null;

                    return $item === null ? null : ['id' => $item->id, 'order' => $order, 'text_html' => Markdown::inline($item->localizedText(), glossary: true), 'checked' => in_array($item->id, $checked, true)];
                }, $step['checklist'] ?? []))),
                'adds' => $step['adds'] ?? [],
                'removes' => $step['removes'] ?? [],
                'show' => $step['show'] ?? [],
                'emit' => $step['emit'] ?? [],
                'cutaway' => (bool) ($step['cutaway'] ?? false),
                'plan' => (bool) ($step['plan'] ?? false),
                // On a track: where the camera stands, and the floor a plan opens.
                'view' => $step['view'] ?? null,
                'level' => $step['level'] ?? null,
            ];
        }
        // Where the plot stands when the module begins: where the one before ended.
        $start = $previous === null ? $config['start'] : ($config['modules'][$previous]['end'] ?? $config['start']);

        return response()->json(['data' => [
            'module' => [
                'id' => $module->id,
                'order' => $module->order,
                'number' => $module->number,
                'title' => $module->localizedTitle(),
                // «Objetivo», «Duración», «Resultado», as the module opens.
                'description_html' => $stamp(Markdown::toHtml($module->localizedDescription(), lineBreaks: true, glossary: true)),
                'quiz_id' => $module->quiz()->value('id'),
            ],
            'province' => $user->province?->localizedName(),
            // A track leaves the course's plot as the module found it, and says what stands on its own lot.
            'track' => $track === null ? null : ['key' => $track['key'], 'place' => $track['place'], 'views' => $track['views']],
            'start' => $track === null ? $start : [...$start, ...$track['start']],
            'start_dusk' => (float) ($previous === null ? 0 : ($config['modules'][$previous]['dusk'] ?? 0)),
            'end' => $track === null ? ($config['modules'][$module->number]['end'] ?? []) : [...$start, ...$track['end']],
            'region' => $region === null ? null : ['name' => $region->name, 'itp' => (float) $region->itp, 'ajd' => (float) $region->ajd],
            // The course is written in Spanish; the 3D script's translations come with the course's (traducciones/).
            'content_locale' => 'es',
            'steps' => $steps,
            // The module's words for what its works name; an object, also when it names nothing.
            'terms' => (object) ($config['terms'][$module->number] ?? []),
            'checklist_total' => $items->count(),
            // Every item of the module with the student's tick, the ones no step names included.
            'checklist' => $items->map(fn (ChecklistItem $item) => ['id' => $item->id, 'checked' => in_array($item->id, $checked, true)])->values(),
        ]]);
    }

    /**
     * A tax as the step shows it: by code, at the rate in force (ITP and AJD
     * of the student's region); by name only, as the lesson writes it, when
     * the platform keeps no rate for it (ICIO, plusvalía…).
     *
     * @param  array{code?: string, name?: string, note?: string}  $tax
     * @param  array<string, mixed>  $parameters
     * @return array{code: ?string, name: string, rate: ?float, region: ?string, note: ?string}
     */
    private function tax(array $tax, array $parameters, ?LegalRegionRate $region): array
    {
        $code = $tax['code'] ?? null;
        $name = $tax['name'] ?? strtoupper((string) $code);
        $note = $tax['note'] ?? null;
        if ($code === 'itp' || $code === 'ajd') {
            return ['code' => $code, 'name' => $name, 'rate' => $region === null ? null : (float) $region->{$code}, 'region' => $region?->name, 'note' => $note];
        }
        $parameter = self::PARAMETERS[$code] ?? null;

        return ['code' => $code, 'name' => $name, 'rate' => $parameter !== null && isset($parameters[$parameter]) ? (float) $parameters[$parameter] : null, 'region' => null, 'note' => $note];
    }

    /**
     * A quote that is a row of one of the lesson's tables, cell by cell under
     * that table's own header (`columns`); null for any other quote.
     *
     * @param  array<string, mixed>  $step
     * @return list<array{label: string, value_html: ?string}>|null
     */
    private function quoteRows(array $step, User $user): ?array
    {
        $quote = trim((string) $step['quote']);
        if (! isset($step['columns']) || ! str_starts_with($quote, '|')) {
            return null;
        }
        $cells = array_map('trim', explode('|', trim($quote, '| ')));

        return array_map(fn (string $label, int $i) => ['label' => $label, 'value_html' => self::cell($cells[$i] ?? '', $user)], $step['columns'], array_keys($step['columns']));
    }

    /**
     * A table cell of the course, Markdown and all («**Ayuntamiento · Urbanismo**»), as inline HTML,
     * with the reader's fingerprint (stamped while it is still a paragraph, as the module page's cells are).
     */
    private static function cell(?string $markdown, User $user): ?string
    {
        $html = ContentFingerprint::stamp(Markdown::toHtml($markdown), $user);

        return $html === null ? null : (string) preg_replace('#^<p>(.*)</p>$#s', '$1', $html);
    }

    /**
     * The websites a step names, from its lesson's entry in
     * config/lesson_resources.php (official addresses, checked there).
     *
     * @param  list<string>  $names
     * @return list<array{name: string, url: string}>
     */
    private function links(?Lesson $lesson, array $names): array
    {
        if ($lesson === null || $names === []) {
            return [];
        }
        $links = collect(LessonResources::entry($lesson)['links'])->keyBy('name');

        return array_values(array_filter(array_map(fn (string $name) => isset($links[$name]) ? ['name' => $name, 'url' => $links[$name]['url']] : null, $names)));
    }

    /**
     * A row of one of the lesson's tables, read as a line: its cells joined
     * by a middle dot, every word as written.
     */
    private static function readable(string $quote): string
    {
        $quote = trim($quote);
        if (! str_starts_with($quote, '|')) {
            return $quote;
        }

        return implode(' · ', array_map('trim', explode('|', trim($quote, '| '))));
    }

    /** The student's autonomous community, from the province they chose. */
    private function region(User $user): ?LegalRegionRate
    {
        if ($user->province_id === null) {
            return null;
        }
        $ccaa = ProvinceGuide::query()->where('province_id', $user->province_id)->value('ccaa');

        return $ccaa === null ? null : LegalRegionRate::query()->where('name', $ccaa)->first();
    }
}
