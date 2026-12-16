<?php

namespace Database\Seeders;

use App\Models\ChecklistItem;
use App\Models\Course;
use App\Support\Course\CourseSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Installs the checklist that closes each module ("## Checklist del Módulo N"
 * in the instructor's package), item by item and word for word.
 *
 * Run again after a new package, it brings each list up to the package while
 * keeping what students ticked: an item whose words are unchanged keeps its
 * row (and its ticks) wherever it moves; an item reworded in the same place,
 * between the same unchanged neighbours, is the same step and is updated in
 * place; an item the package adds is created and one it drops is deleted.
 * A list is the module's of the same number in the package (modules.number),
 * whatever order the modules are shown in; a module the package does not
 * have keeps its list.
 */
class ChecklistSeeder extends Seeder
{
    public function run(): void
    {
        $course = Course::query()->where('slug', CourseSource::COURSE_SLUG)->first();

        if ($course === null) {
            $this->command?->error('Seed the curriculum first (CurriculumV2Seeder).');

            return;
        }

        $lists = array_column(CourseSource::fromConfig()->modules(), 'checklist', 'number');
        $created = $updated = 0;

        DB::transaction(function () use ($course, $lists, &$created, &$updated) {
            foreach ($course->modules()->whereNotNull('number')->get() as $module) {
                if (! array_key_exists($module->number, $lists)) {
                    $this->command?->warn("Module {$module->number} is not in the package: its checklist is left as it is.");

                    continue;
                }

                $existing = $module->checklistItems()->orderBy('order')->get()->values()->all();

                foreach (self::align($existing, $lists[$module->number]) as $order => [$item, $text]) {
                    if ($item === null) {
                        ChecklistItem::create([
                            'module_id' => $module->id,
                            'order' => $order + 1,
                            'text_es' => $text,
                            'text_en' => null, // the translations are CourseTranslationSeeder's
                        ]);
                        $created++;

                        continue;
                    }

                    $item->fill(['order' => $order + 1, 'text_es' => $text]);
                    if ($item->isDirty()) {
                        $item->save();
                        $updated++;
                    }
                }
            }
        });

        $this->command?->info("Checklists seeded: {$created} items created, {$updated} brought up to the package.");
    }

    /**
     * The package's list against the installed one, in the package's order:
     * [installed item or null, text] for each package item. Installed items
     * left without a partner are deleted here (their ticks go with them).
     *
     * 1. An item whose words are unchanged keeps its row, wherever it moved.
     * 2. The longest run of those that kept their order in both lists are the
     *    neighbours: between two of them, reworded items pair up in order and
     *    the rest are new (null) or gone (deleted). An item that moved is no
     *    neighbour, so it cannot make the items it jumped over look new.
     *
     * @param  list<ChecklistItem>  $existing
     * @param  list<string>  $texts
     * @return list<array{0: ChecklistItem|null, 1: string}>
     */
    public static function align(array $existing, array $texts): array
    {
        $exact = [];    // package position => installed position, same words
        $used = [];     // installed positions already paired
        foreach ($texts as $p => $text) {
            foreach ($existing as $i => $item) {
                if (! isset($used[$i]) && $item->text_es === $text) {
                    $exact[$p] = $i;
                    $used[$i] = true;
                    break;
                }
            }
        }

        $paired = array_map(fn (int $i) => $existing[$i], $exact);
        $neighbours = array_map(fn (int $p) => [$p, $exact[$p]], self::longestRun($exact));
        $bounds = [[-1, -1], ...$neighbours, [count($texts), count($existing)]];

        for ($k = 0; $k < count($bounds) - 1; $k++) {
            [[$fromText, $fromItem], [$toText, $toItem]] = [$bounds[$k], $bounds[$k + 1]];
            $reworded = $left = [];
            for ($p = $fromText + 1; $p < $toText; $p++) {
                if (! isset($exact[$p])) {
                    $reworded[] = $p;
                }
            }
            for ($i = $fromItem + 1; $i < $toItem; $i++) {
                if (! isset($used[$i])) {
                    $left[] = $i;
                }
            }
            foreach ($reworded as $n => $p) {
                if (isset($left[$n])) {
                    $paired[$p] = $existing[$left[$n]];
                    $used[$left[$n]] = true;
                }
            }
        }

        foreach ($existing as $i => $gone) {
            if (! isset($used[$i])) {
                $gone->delete();
            }
        }

        return array_map(fn (string $text, int $p) => [$paired[$p] ?? null, $text], $texts, array_keys($texts));
    }

    /**
     * The package positions of the longest run of unchanged items whose
     * installed positions rise with them (in the package's order).
     *
     * @param  array<int, int>  $exact  package position => installed position, by package position
     * @return list<int>
     */
    private static function longestRun(array $exact): array
    {
        $positions = array_keys($exact);
        $length = array_fill(0, count($positions), 1);
        $previous = array_fill(0, count($positions), -1);

        foreach ($positions as $b => $p) {
            for ($a = 0; $a < $b; $a++) {
                if ($exact[$positions[$a]] < $exact[$p] && $length[$b] < $length[$a] + 1) {
                    $length[$b] = $length[$a] + 1;
                    $previous[$b] = $a;
                }
            }
        }

        $run = [];
        for ($k = $positions === [] ? -1 : (int) array_search(max($length), $length, true); $k !== -1; $k = $previous[$k]) {
            array_unshift($run, $positions[$k]);
        }

        return $run;
    }
}
