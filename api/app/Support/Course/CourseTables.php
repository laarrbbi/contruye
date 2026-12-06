<?php

namespace App\Support\Course;

use App\Models\ContentBlock;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\Module;

/**
 * Rows of the course's own tables, read from the stored course text: the
 * introduction's «Las 12 fases» (each phase's short name and what comes out
 * of it) and a module's «Dónde ir» (the institution and, as that module's
 * table has them, what you ask for, what they give you, when or how long).
 * Cells come back as written, in Markdown; nothing is summarised or reworded.
 */
final class CourseTables
{
    /**
     * The columns a «Dónde ir» table can have after the institution, by the
     * heading the course gives them. Not every module has the three: Module 1
     * has «Qué pides», «Qué te dan» and «Plazo / coste orientativo»; Module 6,
     * «Qué pides» and «Cuándo».
     */
    private const WHERE_COLUMNS = [
        'ask' => '/^(Qué pides|Qué haces|Para qué)$/u',
        'get' => '/^Qué te dan?$/u',
        'plazo' => '/^(Plazo\b.*|Cuándo)$/u',
    ];

    /**
     * «Las 12 fases», by phase number, in the reader's language when the
     * introduction is translated (Spanish otherwise).
     *
     * @return array<int, array{name: string, outcome: string}>
     */
    public static function phases(Course $course, ?string $locale = null): array
    {
        $document = CourseDocument::query()->where('course_id', $course->id)->where('slug', 'introduccion')->first();
        if ($document === null) {
            return [];
        }

        $phases = [];
        foreach (self::rows($document->localizedBody($locale)) as $cells) {
            if (count($cells) === 3 && preg_match('/^\d{1,2}$/', $cells[0]) === 1 && ! isset($phases[(int) $cells[0]])) {
                $phases[(int) $cells[0]] = ['name' => $cells[1], 'outcome' => $cells[2]];
            }
        }

        return $phases;
    }

    /**
     * The data rows of a module's «Dónde ir» table, numbered from 1 as they
     * stand in the module (the numbers config/course_world.php refers to).
     * The first column is the institution; the others go by their heading in
     * the Spanish table (WHERE_COLUMNS), a column the module's table does not
     * have being null. `labels` are those headings as the table writes them,
     * in the language read: what each cell is shown under.
     *
     * @return array<int, array{institution: string, ask: ?string, get: ?string, plazo: ?string, labels: array{ask: ?string, get: ?string, plazo: ?string}}>
     */
    public static function whereToGo(Module $module, ?string $locale = 'es'): array
    {
        $block = ContentBlock::query()
            ->where('module_id', $module->id)
            ->whereNull('lesson_id')
            ->where('type', 'overview')
            ->where('body_es', 'like', '## Dónde ir%')
            ->first();
        if ($block === null) {
            return [];
        }

        // Which column is which, from the Spanish headings.
        $header = self::rows($block->body_es, headers: true)[0] ?? [];
        $columns = [];
        foreach (array_slice($header, 1, null, true) as $i => $heading) {
            foreach (self::WHERE_COLUMNS as $column => $pattern) {
                if (preg_match($pattern, $heading) === 1 && ! in_array($column, $columns, true)) {
                    $columns[$i] = $column;
                    break;
                }
            }
        }

        // The table in the language asked for, when it has the same columns.
        $body = $block->localizedBody($locale);
        $headings = self::rows($body, headers: true)[0] ?? [];
        if (count($headings) !== count($header)) {
            [$body, $headings] = [$block->body_es, $header];
        }
        $labels = ['ask' => null, 'get' => null, 'plazo' => null];
        foreach ($columns as $i => $column) {
            $labels[$column] = $headings[$i];
        }

        $rows = [];
        foreach (self::rows($body) as $cells) {
            if ($header === [] || count($cells) !== count($header)) {
                continue;
            }
            $row = ['institution' => $cells[0], 'ask' => null, 'get' => null, 'plazo' => null, 'labels' => $labels];
            foreach ($columns as $i => $column) {
                $row[$column] = $cells[$i];
            }
            $rows[count($rows) + 1] = $row;
        }

        return $rows;
    }

    /**
     * A Markdown text's table rows, each as its trimmed cells, without the
     * separators: the data rows or, when asked, the header rows (the ones
     * above a |---| line).
     *
     * @return list<list<string>>
     */
    private static function rows(?string $markdown, bool $headers = false): array
    {
        $lines = preg_split('/\R/u', (string) $markdown) ?: [];
        $rows = [];
        foreach ($lines as $i => $line) {
            $line = trim($line);
            if (! str_starts_with($line, '|') || ! str_ends_with($line, '|')) {
                continue;
            }
            if (preg_match('/^\|[\s:|-]+\|$/', $line) === 1) {
                continue;
            }
            $next = trim($lines[$i + 1] ?? '');
            if ((preg_match('/^\|[\s:|-]+\|$/', $next) === 1) !== $headers) {
                continue; // a header row among the data, or a data row among the headers
            }
            $cells = explode('|', str_replace('\\|', "\u{E000}", trim($line, '|')));
            $rows[] = array_map(fn (string $cell) => str_replace("\u{E000}", '|', trim($cell)), $cells);
        }

        return $rows;
    }
}
