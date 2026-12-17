<?php

namespace App\Support;

use App\Support\Course\CourseReferenceLinker;
use App\Support\Glossary\GlossaryLinker;
use App\Support\Glossary\GlossaryTerm;
use App\Support\Glossary\GlossaryTermRenderer;
use App\Support\Legal\LegalLinker;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * The course texts are Markdown as the instructor wrote them: tables,
 * bullets, bold, task lists. They are rendered here, on the server, with
 * GitHub's flavour of CommonMark, so every surface (player, landing page,
 * search-engine pages) shows the same thing.
 *
 * Raw HTML in the source is stripped and unsafe links (javascript:, data:…)
 * are dropped: the output is safe to put in the page as is, even if an admin
 * pastes something hostile into a lesson.
 *
 * Every law the text names becomes a link to its official text
 * (Legal\LegalLinker, config/legal.php), without changing a word. In the
 * course's own text ($glossary), each tax and institution also gets an «i»
 * with what it is (Glossary\GlossaryLinker, config/glossary.php); never in an
 * e-mail or a public page, which have no tooltip. There too, a reference to
 * another lesson or module («Lección 4.2») links to it (Course\CourseReferenceLinker).
 */
final class Markdown
{
    /** @var array<string, MarkdownConverter> */
    private static array $converters = [];

    /**
     * @param  bool  $lineBreaks  keep each source line on its own line — for
     *                            short texts written line by line, like a
     *                            module's "Objetivo / Duración" header
     * @param  bool  $glossary  mark the taxes and institutions (course text in the app)
     * @param  bool  $references  with $glossary, link «Lección 4.2», «Módulo 9» to that place;
     *                            off for a short field shown inside a control (a checklist step)
     */
    public static function toHtml(?string $markdown, bool $lineBreaks = false, bool $glossary = false, bool $references = true): ?string
    {
        if ($markdown === null || trim($markdown) === '') {
            return null;
        }

        return trim((string) self::converter($lineBreaks, $glossary, $glossary && $references)->convert($markdown));
    }

    /**
     * The same text without any markup, for a meta description or a search
     * result: "**Objetivo:** comprar…" → "Objetivo: comprar…".
     */
    public static function toText(?string $markdown): ?string
    {
        $html = self::toHtml($markdown);

        if ($html === null) {
            return null;
        }

        $text = html_entity_decode(strip_tags(str_replace(['</p>', '<br />', '</li>'], ["\n", "\n", "\n"], $html)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace("/\n{2,}/", "\n", $text));
    }

    /**
     * A short plain-text field (a province's planning law, a legal
     * parameter's basis) as inline HTML: the text as written, its laws and web
     * addresses linked, each of its lines a line, without the wrapping paragraph.
     */
    public static function inline(?string $text, bool $glossary = false): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        // The field is text, not Markdown: each punctuation mark is escaped, so
        // none of it becomes markup or an entity («&copy;» stays as written),
        // and a line that starts with spaces is not a block of code. A web
        // address is a link of its own, whole and wherever it stands («véase
        // «https://…»»): escaped for the autolinker, it was linked as «https://www».
        $source = '';
        foreach (self::textAndAddresses((string) preg_replace('/^[ \t]+/m', '', trim($text))) as [$isAddress, $piece]) {
            $source .= $isAddress
                ? '['.self::escaped($piece).'](<'.self::escaped((stripos($piece, 'www.') === 0 ? 'http://' : '').$piece).'>)'
                : self::escaped($piece);
        }

        // No links to lessons: such a field sits inside a control (a checklist
        // step's label) or a table cell, where a link would be a second click.
        $html = (string) self::toHtml($source, lineBreaks: true, glossary: $glossary, references: false);

        // Two paragraphs are two lines, as two lines are.
        return (string) preg_replace(['#</p>\s*<p>#', '#<br />\s*#', '#^<p>(.*)</p>$#s'], ['<br />', '<br />', '$1'], $html);
    }

    /** Every ASCII punctuation mark escaped: Markdown reads it as the mark itself. */
    private static function escaped(string $text): string
    {
        return (string) preg_replace('/([!-\/:-@\[-`{-~])/', '\\\\$1', $text);
    }

    /**
     * The text cut into its web addresses and the rest. An address is the
     * characters a URL may hold; the punctuation that ends it ends the
     * sentence, as GitHub reads it: «(véase https://www.boe.es/x).» keeps «).»
     * outside, a parenthesis the address opened stays in.
     *
     * @return list<array{0: bool, 1: string}> [is an address, the piece]
     */
    private static function textAndAddresses(string $text): array
    {
        $pieces = [];
        $from = 0;
        preg_match_all('#(?<![\pL\pN@._/-])(?:https?://|www\.)[\pL\pM\pN\-._~:/?\#\[\]@!$&\'()*+,;=%]+#iu', $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$address, $at]) {
            while ($address !== '' && (
                str_contains('.,:;!?*_~\'', substr($address, -1))
                || (str_ends_with($address, ')') && substr_count($address, ')') > substr_count($address, '('))
                || (str_ends_with($address, ']') && substr_count($address, ']') > substr_count($address, '['))
            )) {
                $address = substr($address, 0, -1);
            }
            // «https://» with nothing after it is a word, not an address.
            if (preg_match('#^(?:https?://|www\.)[\pL\pN]#iu', $address) !== 1) {
                continue;
            }
            if ($at > $from) {
                $pieces[] = [false, substr($text, $from, $at - $from)];
            }
            $pieces[] = [true, $address];
            $from = $at + strlen($address);
        }
        if ($from < strlen($text)) {
            $pieces[] = [false, substr($text, $from)];
        }

        return $pieces;
    }

    /** Forget the converters (tests that change config('legal')). */
    public static function flush(): void
    {
        self::$converters = [];
        GlossaryLinker::flush();
    }

    private static function converter(bool $lineBreaks, bool $glossary = false, bool $references = false): MarkdownConverter
    {
        $key = ($lineBreaks ? 'breaks' : 'default').($glossary ? '+glossary' : '').($references ? '+references' : '');

        if (! isset(self::$converters[$key])) {
            $environment = new Environment([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 20,
                'renderer' => ['soft_break' => $lineBreaks ? "<br />\n" : "\n"],
            ]);
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new GithubFlavoredMarkdownExtension);
            $environment->addEventListener(DocumentParsedEvent::class, new LegalLinker);
            if ($glossary) {
                // Course text: its pictograms in type, not emoji.
                $environment->addEventListener(DocumentParsedEvent::class, new CourseTypography, 10);
                // «Lección 4.2», «Módulo 9»: a link to that place in the player.
                if ($references) {
                    $environment->addEventListener(DocumentParsedEvent::class, new CourseReferenceLinker, -5);
                }
                // After the laws: a term inside a law's link stays part of the link.
                $environment->addEventListener(DocumentParsedEvent::class, new GlossaryLinker, -10);
                $environment->addRenderer(GlossaryTerm::class, new GlossaryTermRenderer);
            }
            self::$converters[$key] = new MarkdownConverter($environment);
        }

        return self::$converters[$key];
    }
}
