<?php

namespace App\Services;

use App\Contracts\DecreeAmendmentParser;
use App\Contracts\DecreeAwardeeBlockParser;
use App\Contracts\DecreeAwardeeParser;
use App\Contracts\DecreeMetaParser;
use App\Contracts\PresidentDecreeHtmlFetcher as PresidentDecreeHtmlFetcherContract;
use App\Exceptions\DecreeParseException;
use App\Models\Award;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;

class PresidentDecreeParser implements DecreeAmendmentParser, DecreeAwardeeBlockParser, DecreeAwardeeParser, DecreeMetaParser
{
    private const array UKRAINIAN_MONTHS = [
        'січня' => 1, 'лютого' => 2, 'березня' => 3, 'квітня' => 4,
        'травня' => 5, 'червня' => 6, 'липня' => 7, 'серпня' => 8,
        'вересня' => 9, 'жовтня' => 10, 'листопада' => 11, 'грудня' => 12,
    ];

    /**
     * The Cyrillic letters the site sometimes types in place of the digits of a date,
     * as in "З січня 2015 року" or "З0 листопада 2016 року".
     */
    private const array CYRILLIC_DIGIT_LOOKALIKES = [
        'З' => '3', 'з' => '3',
        'О' => '0', 'о' => '0',
        'І' => '1', 'і' => '1',
    ];

    /**
     * The day, month and year that close the body of a decree.
     *
     * The decree writes the date after the signature of the President, and the site
     * sometimes glues the two together, as in "ПОРОШЕНКО10 жовтня 2015 року", so the
     * match does not require a word boundary. The day and the year accept the Cyrillic
     * lookalikes of the digits as well, because the site mistypes them from time to time.
     */
    private const string DECREE_DATE_PATTERN = '/(?<!\d)(?<day>[0-9ЗзОоІі]{1,2})\s+(?<month>[а-яіїєґ]+)\s+(?<year>[0-9ЗзОоІі]{4})\s+ро[кр]у(?!\p{L})/ui';

    /**
     * Every awarding paragraph opens with the verb, whether it holds the award alone
     * or carries the single awardee of the decree in the same sentence.
     *
     * A paragraph may be numbered, as in "1. Присудити Національну премію України
     * імені Бориса Патона 2026 року:", because the decrees that award prizes number
     * the clauses that follow the preamble.
     */
    private const string AWARD_PARAGRAPH_PATTERN = '/^(?:\d+\.\s*)?(?<verb>Нагородити|Присвоїти|Присудити)\s+(?<award>.+)$/iu';

    /**
     * The awarding verb that opens the paragraph, however the paragraph is numbered.
    /**
     * The characters a decree writes the dash that separates the awardee name from the
     * rank with, split by whether the character may also stand inside a word.
     *
     * The decrees are typed by hand on the site of the President, so the dash is any of
     * several: the plain hyphen, the typographic hyphens, the figure, en and em dashes,
     * the horizontal bar and the minus sign.
     *
     * A hyphen stands inside a surname and a given name as well, as in
     * "КОСТЕНКО-СИДОРЕНКА" and "Магіра-огли", while a dash never does. Splitting a name
     * on a hyphen would cut the surname and hand its tail to the rank, so the hyphens are
     * tried after the dashes and only where no capital letter follows them.
     */
    private const string PHRASE_DASH_CLASS = '\x{2012}-\x{2015}\x{2212}';

    private const string HYPHEN_CLASS = '\-\x{2010}\x{2011}';

    /** Every character a decree may write the dash of the rank with. */
    private const string DASH_CLASS = self::HYPHEN_CLASS.self::PHRASE_DASH_CLASS;

    private const string AWARD_VERB_PATTERN = '/^(?:\d+\.\s*)?(?:Нагородити|Присвоїти|Присудити)\s+/iu';

    /**
     * An awarding paragraph that carries its awardee too is split on the awardee name,
     * which the fully capitalized surname followed by the given name marks. The given
     * name keeps the degree of an order, written as "ІІ ступеня", from passing for a
     * surname.
     */
    private const string INLINE_AWARDEE_PATTERN = '/^(?<award>.+?)\s+(?<awardee>[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`´-]+\s+[А-ЯІЇЄҐ][\p{L}’\'ʼ`´-]*(?:\s.*)?)$/u';

    /**
     * Some decrees write the given name before the fully capitalized surname, as in
     * "Нагородити орденом Європи Урсулу фон дер ЛЯЄН — Президента Європейської
     * Комісії". The particles of a foreign surname stay lowercase between the given
     * name and the surname.
     *
     * The dash is required here, because an award may end with a capitalized word and
     * a Roman numeral, as in "орденом княгині Ольги ІІІ ступеня", which would
     * otherwise pass for such a name.
     */
    private const string INLINE_GIVEN_NAME_FIRST_PATTERN = '/^(?<award>.+?)\s+(?<awardee>[А-ЯІЇЄҐ][\p{L}’\'ʼ`´-]*(?:\s+[а-яіїєґ’\'ʼ`´-]+)*\s+[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`´-]+(?:\s*\(посмертно\))?\s*['.self::DASH_CLASS.']\s*.+)$/u';

    /**
     * The dash that separates the awardee name from the rank, in any form the decree types.
     *
     * The decree also writes dashes inside the rank, as in "художнього керівника –
     * директора" or "народного депутата I – IV скликань", so the separator is the first
     * dash of the line rather than the first phrase dash anywhere in it. A hyphen stands
     * inside a name as well, as in "КОСТЕНКО-СИДОРЕНКА" and "Андрійовичу-молодшому",
     * so a hyphen counts as the separator only where no capital letter follows it.
     */
    private const string AWARDEE_DASH_PATTERN = '/['.self::DASH_CLASS.'](?![А-ЯІЇЄҐA-Z])/u';

    /**
     * The posthumous marker the decrees write between the name and the dash of the rank,
     * as in "ДЕМИДЕНКА Сергія Володимировича (посмертно) - полковника".
     */
    private const string NAME_POSTHUMOUS_PATTERN = '/\s*\((?<is_posthumous>посмертно)\)\s*$/u';

    /**
     * The decrees about the Hero of Ukraine title write the marker after the rank,
     * as in "– полковнику (посмертно)", while the decrees about state awards write
     * it between the name and the rank.
     */
    private const string TRAILING_POSTHUMOUS_PATTERN = '/(?:^|\s)\((?<is_posthumous>посмертно)\)\s*\.?\s*$/u';

    private const string AWARD_QUOTE_PATTERN = '/["“”„‟«»]/u';

    /**
     * A decree may write the award name in two paragraphs: the awarding paragraph
     * opens it and the paragraph below holds its quoted part, as in
     * `Нагородити відзнакою Президента України` followed by
     * `"Національна легенда України"`.
     *
     * Such a paragraph carries no awardee, so it has to be joined to the award
     * instead of passing for an awardee line. The quotes are what tells it apart
     * from the awardee lines, which are never quoted as a whole.
     */
    private const string AWARD_CONTINUATION_PATTERN = '/^[«“„"”‟][^«»“”„‟"]+[»“”„"‟]\s*\.?$/u';

    /**
     * The Hero of Ukraine title is awarded with the order "Золота Зірка" or with the
     * order of the State, and the decrees name every one of those combinations at
     * length. Some of them write the title in the genitive case. The title stays a
     * single award, so all of those names collapse into its name.
     */
    private const string HERO_OF_UKRAINE_AWARD = Award::HERO_OF_UKRAINE_NAME;

    private const string HERO_OF_UKRAINE_AWARD_PATTERN = '/^звання Геро[яй] України(?!\p{L})/u';

    /**
     * The phrases the decree page uses to name the subject of the decree.
     *
     * The state awards phrase is written as "Про відзначення державними нагородами
     * України", while a decree that confers the Hero of Ukraine title names the title
     * itself, as in "Про присвоєння звання Герой України".
     */
    private const string STATE_AWARDS_DESCRIPTION_MARKER = 'ПРО ВІДЗНАЧЕННЯ ДЕРЖАВНИМИ НАГОРОДАМИ';

    private const string HERO_OF_UKRAINE_DESCRIPTION_MARKER = 'ЗВАННЯ ГЕРОЙ УКРАЇНИ';

    /**
     * The noun the description of a decree that confers the title is built around,
     * as in "Про присвоєння звання Герой України".
     *
     * The site mistypes the word from time to time ("присвосння"), so the vowel
     * before the doubled "н" is optional. The doubled "н" itself is required: a
     * decree about aid to the heroes names the title with the participle instead
     * ("особам, яким присвоєно звання Герой України") and does not confer it.
     */
    private const string HERO_OF_UKRAINE_CONFERRAL_PATTERN = '/ПРИСВО[ЄЕС]?НН/u';

    /**
     * The description of a decree that confers honorary titles names them, as in
     * "Про присвоєння почесних звань працівникам ...".
     *
     * Ан honorary title is a state award as well, so such decrees are imported
     * along with the decrees about orders and medals. The site mistypes the
     * conferral word from time to time, so the vowel before the doubled "н" is
     * optional here too.
     */
    private const string HONORARY_TITLE_DESCRIPTION_PATTERN = '/ПРИСВО[ЄЕС]?НН\p{L}*\s+ПОЧЕСН/u';

    /**
     * The description of a decree that names the awards it confers instead of
     * grouping them, as in "Про нагородження орденом «За мужність»" or
     * "Про нагородження М.Трамп орденом княгині Ольги". Such a decree honours
     * either one person or a whole list of them, so both forms are imported.
     *
     * The marker has to open the description: the decrees that amend an awarding
     * decree name it further down ("Про внесення змін до Указу ... про
     * нагородження ...") and award nobody. The leading non-letter run keeps a
     * zero-width space or a byte order mark from hiding the marker.
     */
    private const string AWARDING_DESCRIPTION_PATTERN = '/^[^\p{L}]*ПРО НАГОРОДЖЕННЯ(?!\p{L})/u';

    /**
     * The description of a decree that amends other decrees, as in "Про внесення змін
     * до деяких указів Президента України".
     *
     * Such a decree awards nobody: it rewrites the positions of the awarding decrees
     * that were published earlier. The marker has to open the description for the same
     * reason it opens it in the awarding decrees, and the leading non-letter run keeps
     * a zero-width space or a byte order mark from hiding it.
     */
    private const string AMENDMENT_DESCRIPTION_PATTERN = '/^[^\p{L}]*ПРО ВНЕСЕННЯ ЗМІН/u';

    /**
     * The paragraph that names the decree an amending decree changes, as in
     * "в Указі Президента України від 14 серпня 2014 року № 651/2014".
     *
     * The preposition and the word "Указі" are required: the preamble of the amending
     * decree cites the procedure it follows ("затвердженого Указом Президента України
     * від 19 лютого 2003 року № 138/2003"), and that citation names no target.
     */
    private const string AMENDED_DECREE_PATTERN = '/в Указі Президента України від\s+(?<date>\d{1,2}\s+[а-яіїєґ]+\s+\d{4}\s+року)\s+№\s*(?<number>\d+\/\d{4})/ui';

    /**
     * The entry that rewrites a position of a target decree, as in
     * "позицію «МАКАРА Василя Євгеновича» викласти в такій редакції".
     *
     * The entry belongs to the decree the paragraph above names, so counting the
     * entries tells how many positions the amending decree rewrites in that decree.
     */
    private const string AMENDED_POSITION_PATTERN = '/позицію\s*[«“„"]/u';

    /**
     * A decree that confers honorary titles writes every title in quotes on a line
     * of its own, as in "«НАРОДНИЙ АРТИСТ УКРАЇНИ»", and the awardees follow it.
     * The line names no awardee, so it is skipped. The site types the quotes
     * differently from page to page, so every style the decrees use is accepted.
     */
    private const string HONORARY_TITLE_HEADING_PATTERN = '/^[«“„"”‟][^«»“”„‟"]+[»“”„"‟]\s*[:.]?$/u';

    /**
     * The marker an awarding paragraph that opens the honorary title group is read with.
     *
     * The titles themselves follow the paragraph as headings, so the paragraph carries
     * no award of its own.
     */
    private const string HONORARY_TITLE_MARKER = '__honorary_title__';

    /**
     * The date the Law of Ukraine "On State Awards of Ukraine" was adopted.
     *
     * The honorary titles the decrees conferred before it are separate awards rather
     * than the titles the law lists.
     */
    private const string STATE_AWARDS_LAW_DATE = '2000-03-16';

    /**
     * The corrected spellings of the honorary titles the site mistypes.
     *
     * @var array<string, string>
     */
    private const array HONORARY_TITLE_ALIASES = [
        'заслужении артист україни' => 'заслужений артист україни',
        'заслужений діяч мистетв україни' => 'заслужений діяч мистецтв україни',
        'заслужений діяч науки і техніки україні' => 'заслужений діяч науки і техніки україни',
        'заслужений машинобудівник ykpaїни' => 'заслужений машинобудівник україни',
        'заслужений працвник фізичної культури і спорту україни' => 'заслужений працівник фізичної культури і спорту україни',
        'заслужений працівник куль тури україни' => 'заслужений працівник культури україни',
        'заслужений працівник культури' => 'заслужений працівник культури україни',
        'заслужений працівник народної осіти україни' => 'заслужений працівник народної освіти україни',
        'заслужений працівник фізичної культури та спорту україни' => 'заслужений працівник фізичної культури і спорту україни',
        'заслужений працівник фізічної культури і спорту україни' => 'заслужений працівник фізичної культури і спорту україни',
        'заслуженим машинобудівник україни' => 'заслужений машинобудівник україни',
        'заслуженим працівник культури україни' => 'заслужений працівник культури україни',
        'заслуженим працівник освіти україни' => 'заслужений працівник освіти україни',
        'заслуженим працівник соціальної сфери україни' => 'заслужений працівник соціальної сфери україни',
        'заслуженим працівник сільського господарства україни' => 'заслужений працівник сільського господарства україни',
        'заслужений працівник сільського господартва україни' => 'заслужений працівник сільського господарства україни',
        'заслуженим юрист україни' => 'заслужений юрист україни',
        'заслуженний лікар україни' => 'заслужений лікар україни',
        'заслужний юрист україни' => 'заслужений юрист україни',
    ];

    /**
     * The verb a decree that approves a state prize opens its award paragraph with,
     * as in "Присудити премії Президента України для молодих вчених 2026 року:".
     */
    private const string PRIZE_AWARD_VERB = 'Присудити';

    /**
     * The description of a decree that approves a state prize names the prize, as in
     * "Про присудження Національної премії України імені Тараса Шевченка".
     *
     * The marker has to open the description, the same way it opens it in the awarding
     * decrees: the decrees that amend a prize decree name it further down ("Про
     * внесення змін до Указу ... про присудження премії ...") and award nobody. The
     * leading non-letter run keeps a zero-width space or a byte order mark from hiding
     * the marker.
     */
    private const string PRIZE_DESCRIPTION_PATTERN = '/^[^\p{L}]*ПРО ПРИСУДЖ/u';

    /**
     * The award word of the description tells a prize from a scholarship or a grant,
     * which are conferred with the same verb.
     */
    private const string PRIZE_DESCRIPTION_AWARD_STEM = 'ПРЕМІ';

    /**
     * The prizes of the President of Ukraine, as in "Про присудження премій Президента
     * України для молодих вчених 2026 року".
     *
     * They are not state awards, so the registry does not record them, even though the
     * site lists them with the decree searches about prizes.
     */
    private const string PRESIDENT_PRIZE_DESCRIPTION_PATTERN = '/ПРЕМІ\p{L}*\s+ПРЕЗИДЕНТА\s+УКРАЇНИ/u';

    /**
     * The work the prize was awarded for closes the entry of its laureates behind a
     * dash, as in "… – за створення повнометражного документального фільму".
     *
     * A decree that lists several laureates in one entry separates them with commas,
     * so only a dash followed by the word "за" marks the closing phrase. The decrees
     * type the dash apart from the word sometimes, as in "БАЛАЯНУ Роману
     * Гургеновичу— за видатний внесок".
     */
    private const string PRIZE_WORK_PATTERN = '/['.self::DASH_CLASS.']\\s*за(?!\\p{L}).*$/u';

    /**
     * The entry that names the work rather than a laureate, as in
     * `– за роботу "Прогнозування властивостей елементів конструкцій …":`.
     */
    private const string PRIZE_WORK_HEADING_PATTERN = '/^['.self::DASH_CLASS.']\\s*за(?!\\p{L})/u';

    /**
     * The punctuation a decree puts around the rank of a laureate rather than into it:
     * the end of the clause and the dash the rank is separated with.
     *
     * The quotes are left out on purpose: a rank ends with the name of an institution in
     * quotes, as in the name of a polytechnic, and trimming it would leave them unbalanced.
     */
    private const string PRIZE_RANK_TRIM = " \t\n\r\0\x0B.,;:…".self::DASH_CLASS;

    /**
     * How many words the label of a rank may take when it stands before the name of its
     * laureate, as in "режисерці ЖУРБІ Ользі Миколаївні".
     *
     * A name that follows a whole description closes that description rather than naming
     * a laureate, as in "… Інституту металофізики імені Г.В.Курдюмова НАН України", де
     * великі літери є абревіатурою академії.
     *
     * The decrees write a rank before a name as a short label of at most four words
     * ("кінорежисеру та сценаристу"), while a description that runs into capitals takes
     * eight and більше, so the cap keeps the two apart with room to spare.
     */
    private const int PRIZE_LABEL_WORDS = 5;

    /**
     * The name of a prize laureate: the surname in capitals, followed by the given name
     * and the patronymic, as in "ПЛАКОШ Андріяні Іванівні".
     *
     * The given name and the patronymic keep the usual capitalization, which is what tells
     * a laureate from the words of the prize title and of the work.
     *
     * A name of the East keeps a particle of its own behind the patronymic, as in "АЛІЄВУ
     * Ельчину Бахтияру огли", and the particle joins the name only where the dash of the
     * rank follows it, so that a lowercase word of a rank is never read as a patronymic.
     */
    private const string PRIZE_NAME_PATTERN = '/[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`]*(?:['.self::HYPHEN_CLASS.'][А-ЯІЇЄҐ’\'ʼ`]+)*(?:\s+[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`]*(?:['.self::HYPHEN_CLASS.'][А-ЯІЇЄҐ]?[а-яіїєґ’\'ʼ`]+)*){1,2}(?:\s+[а-яіїєґ’\'ʼ`]+(?=\s*['.self::DASH_CLASS.']\s))?/u';

    /** @var array<string, string> */
    private array $numberCache = [];

    /** @var array<string, string> */
    private array $htmlCache = [];

    /** @var array<string, array{number: string, date: string}> */
    private array $runtimeCache = [];

    /** @var array<string, list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>> */
    private array $awardeesCache = [];

    /** @var array<string, string> */
    private array $descriptionCache = [];

    /** @var array<string, list<array{number: string, date: string, positions_count: int}>> */
    private array $amendedDecreesCache = [];

    public function __construct(
        private readonly PresidentDecreeHtmlFetcherContract $htmlFetcher,
        private readonly AwardNameNormalizer $awardNameNormalizer,
    ) {}

    /**
     * Use the already fetched page of the decree instead of asking the fetcher again.
     */
    public function preloadHtml(string $decreeUrl, string $html): void
    {
        $this->htmlCache[$decreeUrl] = $html;
    }

    public function getDecreeNumber(string $decreeUrl): string
    {
        if (isset($this->numberCache[$decreeUrl])) {
            return $this->numberCache[$decreeUrl];
        }
        $document = HTMLDocument::createFromString($this->fetchCachedHtml($decreeUrl), LIBXML_NOERROR);
        $this->assertSupportedDecree($this->buildDescriptionHaystack($document), $decreeUrl);
        $number = $this->parseDecreeNumber($document, $decreeUrl);
        // The legacy decrees of 2000-2004 do not write the date into the body of the
        // document, so the synchronizer takes it from the search list; the malformed
        // dates of the later decrees still have to fail the import here.
        if (! $this->isLegacyDecree($number)) {
            $this->parseDecreeDate($document, $decreeUrl);
        }

        return $this->numberCache[$decreeUrl] = $number;
    }

    /**
     * Tell whether the decree belongs to the legacy documents that carry no body date.
     */
    private function isLegacyDecree(string $number): bool
    {
        $year = (int) explode('/', $number, 2)[1];

        return $year <= 2004;
    }

    /**
     * Fetch the page of the decree once per parser instance.
     */
    private function fetchCachedHtml(string $decreeUrl): string
    {
        return $this->htmlCache[$decreeUrl] ??= $this->htmlFetcher->fetchHtml($decreeUrl);
    }

    public function getDecreeDate(string $decreeUrl): CarbonImmutable
    {
        return CarbonImmutable::parse($this->getParsedMeta($decreeUrl)['date']);
    }

    public function isHeroDecree(string $decreeUrl): bool
    {
        $haystack = $this->getDescriptionHaystack($decreeUrl);

        return str_contains($haystack, self::HERO_OF_UKRAINE_DESCRIPTION_MARKER)
            && preg_match(self::HERO_OF_UKRAINE_CONFERRAL_PATTERN, $haystack) === 1;
    }

    public function isAmendmentDecree(string $decreeUrl): bool
    {
        return $this->isAmendmentDescription($this->getDescriptionHaystack($decreeUrl));
    }

    /**
     * Read the decrees the given amending decree changes.
     *
     * @return list<array{number: string, date: string, positions_count: int}>
     */
    public function getAmendedDecrees(string $decreeUrl): array
    {
        return $this->amendedDecreesCache[$decreeUrl] ??= $this->parseAmendedDecrees(
            $this->fetchCachedHtml($decreeUrl),
            $decreeUrl,
        );
    }

    private function getDescriptionHaystack(string $decreeUrl): string
    {
        return $this->descriptionCache[$decreeUrl] ??= $this->buildDescriptionHaystack(
            HTMLDocument::createFromString($this->fetchCachedHtml($decreeUrl), LIBXML_NOERROR),
        );
    }

    /**
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    public function getAwardees(string $decreeUrl): array
    {
        return $this->awardeesCache[$decreeUrl] ??= $this->parseAwardees(
            $this->fetchCachedHtml($decreeUrl),
            $decreeUrl,
        );
    }

    /**
     * @return array{number: string, date: string}
     */
    private function getParsedMeta(string $decreeUrl): array
    {
        return $this->runtimeCache[$decreeUrl] ??= $this->parseMeta(
            $this->fetchCachedHtml($decreeUrl),
            $decreeUrl
        );
    }

    /**
     * @return array{number: string, date: string}
     */
    private function parseMeta(string $html, string $decreeUrl): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $this->assertSupportedDecree($this->buildDescriptionHaystack($document), $decreeUrl);

        return [
            'number' => $this->parseDecreeNumber($document, $decreeUrl),
            'date' => $this->parseDecreeDate($document, $decreeUrl)->toDateString(),
        ];
    }

    private function assertSupportedDecree(string $haystack, string $decreeUrl): void
    {
        if ($this->isAmendmentDescription($haystack)) {
            return;
        }

        if (
            ! str_contains($haystack, self::STATE_AWARDS_DESCRIPTION_MARKER)
            && ! (str_contains($haystack, self::HERO_OF_UKRAINE_DESCRIPTION_MARKER)
                && preg_match(self::HERO_OF_UKRAINE_CONFERRAL_PATTERN, $haystack) === 1)
            && preg_match(self::HONORARY_TITLE_DESCRIPTION_PATTERN, $haystack) !== 1
            && preg_match(self::AWARDING_DESCRIPTION_PATTERN, $haystack) !== 1
            && ! $this->isPrizeDescription($haystack)
        ) {
            throw new DecreeParseException(
                __('Decree is not about state awards [:url].', ['url' => $decreeUrl])
            );
        }
    }

    /**
     * Tell whether the description of the decree names a state prize.
     *
     * The site searches its documents by the exact phrase, so the prize decrees are
     * listed by the searches that name a prize, and the description of such a decree
     * carries both the word the prize is conferred with and the word of the award
     * itself. Requiring both keeps a decree about a scholarship, a grant or a life-time
     * payment, which are conferred with the same verb, out of the prize award.
     */
    private function isPrizeDescription(string $haystack): bool
    {
        return preg_match(self::PRIZE_DESCRIPTION_PATTERN, $haystack) === 1
            && str_contains($haystack, self::PRIZE_DESCRIPTION_AWARD_STEM)
            && preg_match(self::PRESIDENT_PRIZE_DESCRIPTION_PATTERN, $haystack) !== 1;
    }

    private function buildDescriptionHaystack(HTMLDocument $document): string
    {
        $description = trim((string) $document->querySelector('meta[name="description"]')?->getAttribute('content'));
        $ogDescription = trim((string) $document->querySelector('meta[property="og:description"]')?->getAttribute('content'));
        $twitterDescription = trim((string) $document->querySelector('meta[name="twitter:description"]')?->getAttribute('content'));
        $shortDesc = trim((string) $document->querySelector('.short_desc p')?->textContent);

        return Str::squish(mb_strtoupper(implode(' ', array_filter([
            $description,
            $ogDescription,
            $twitterDescription,
            $shortDesc,
        ]))));
    }

    private function parseDecreeNumber(HTMLDocument $document, string $decreeUrl): string
    {
        $heading = trim((string) $document->querySelector('.document_page h1[itemprop="name"]')?->textContent)
            ?: trim((string) $document->querySelector('title')?->textContent);

        $normalizedHeading = Str::squish($heading);

        $number = Str::match('/№\s*([0-9]+\/[0-9]{4})/u', $normalizedHeading);

        if (empty($number)) {
            throw new DecreeParseException(__('Unable to parse decree number [:url].', ['url' => $decreeUrl]));
        }

        return $number;
    }

    private function parseDecreeDate(HTMLDocument $document, string $decreeUrl): CarbonImmutable
    {
        $articleBodyText = trim((string) $document->querySelector('div[itemprop="articleBody"]')?->textContent);

        if (preg_match_all(self::DECREE_DATE_PATTERN, Str::squish($articleBodyText), $dates, PREG_SET_ORDER) === 0) {
            throw new DecreeParseException(__('Unable to parse decree date [:url].', ['url' => $decreeUrl]));
        }

        $date = $dates[count($dates) - 1];

        $dateLiteral = sprintf(
            '%s %s %s року',
            strtr($date['day'], self::CYRILLIC_DIGIT_LOOKALIKES),
            $date['month'],
            strtr($date['year'], self::CYRILLIC_DIGIT_LOOKALIKES),
        );

        return $this->resolveUkrainianDate($dateLiteral, $decreeUrl);
    }

    private function resolveUkrainianDate(string $dateLiteral, string $decreeUrl): CarbonImmutable
    {
        if (! preg_match('/^(?<day>\d{1,2})\s+(?<month>[а-яіїєґ]+)\s+(?<year>\d{4})\s+року$/ui', trim($dateLiteral), $parts)) {
            throw new DecreeParseException(__('Unexpected decree date format [:url]: :date', [
                'url' => $decreeUrl,
                'date' => $dateLiteral,
            ]));
        }

        $month = self::UKRAINIAN_MONTHS[mb_strtolower($parts['month'])] ?? null;

        if ($month === null) {
            throw new DecreeParseException(__('Unknown Ukrainian month [:url]: :month', [
                'url' => $decreeUrl,
                'month' => $parts['month'],
            ]));
        }

        return CarbonImmutable::createFromFormat('!Y-n-j', "{$parts['year']}-{$month}-{$parts['day']}")
            ?: throw new DecreeParseException(__('Invalid decree date value [:url]: :date', [
                'url' => $decreeUrl,
                'date' => $dateLiteral,
            ]));
    }

    /**
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    private function parseAwardees(string $html, string $decreeUrl): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $haystack = $this->buildDescriptionHaystack($document);
        $this->assertSupportedDecree($haystack, $decreeUrl);

        // An amending decree quotes the positions it rewrites, and a quoted position may
        // open with the awarding verb, so it must never pass for a decree that awards.
        if ($this->isAmendmentDescription($haystack)) {
            return [];
        }

        $articleBody = $document->querySelector('div[itemprop="articleBody"]');

        if ($articleBody === null) {
            throw new DecreeParseException(__('Unable to parse decree awardees [:url].', ['url' => $decreeUrl]));
        }

        $blocks = $this->readBlocks($articleBody);

        $prizeAwardName = $this->isPrizeDescription($haystack)
            ? $this->resolvePrizeAwardName($document)
            : null;

        return $this->getAwardeesFromBlocks($blocks, $decreeUrl, $prizeAwardName);
    }

    /**
     * Read the awardees of already normalised text blocks of a decree.
     *
     * @param  list<string>  $blocks
     * @return list<array{full_name: string, rank: string, award: string, is_posthumous: bool}>
     */
    public function getAwardeesFromBlocks(
        array $blocks,
        string $decreeUrl,
        ?string $prizeAwardName = null,
        ?CarbonImmutable $decreeDate = null,
    ): array {
        $isBeforeStateAwardsLaw = $decreeDate !== null
            && $decreeDate->lt(CarbonImmutable::parse(self::STATE_AWARDS_LAW_DATE));
        $awardees = [];
        $award = '';
        $hasAwardStarted = false;
        $isHonoraryTitleSection = false;
        $honoraryTitle = null;
        $awardPosthumous = false;
        $blockCount = count($blocks);

        for ($index = 0; $index < $blockCount; $index++) {
            $text = $blocks[$index];

            if ($isHonoraryTitleSection && $this->isHonoraryTitleHeading($text)) {
                $honoraryTitle = $this->awardNameNormalizer->honoraryTitle(
                    $this->normalizeHonoraryTitleName($text),
                    $isBeforeStateAwardsLaw,
                );

                continue;
            }

            $awardParagraph = $this->parseAwardParagraph($text, $prizeAwardName, $isBeforeStateAwardsLaw);

            if ($awardParagraph === null) {
                if (! $hasAwardStarted) {
                    continue;
                }

                $awardeeText = $text;
            } else {
                $hasAwardStarted = true;
                $awardeeText = $awardParagraph['awardee'] ?? '';
                $award = $awardParagraph['award'];
                $awardPosthumous = $awardParagraph['all_posthumous'];

                $isHonoraryParagraph = $this->isHonoraryAwardingParagraph($text);

                if ($isHonoraryParagraph) {
                    $isHonoraryTitleSection = true;
                    $honoraryTitle = $award === self::HONORARY_TITLE_MARKER ? null : $award;
                } else {
                    $isHonoraryTitleSection = false;
                    $honoraryTitle = null;
                }

                if ($awardeeText === '' && ! $isHonoraryParagraph && ($prizeAwardName === null || $award !== $prizeAwardName)) {
                    [$award, $index] = $this->joinAwardContinuation($award, $blocks, $index);
                }

                if ($awardeeText === '') {
                    continue;
                }
            }

            // Every state prize of the decree is recorded under its own award, and its
            // laureates follow the prize rules instead of the award ones.
            if ($prizeAwardName !== null && $award === $prizeAwardName) {
                foreach ($this->parsePrizeEntry($awardeeText) as $prizeAwardee) {
                    $awardees[] = [
                        'full_name' => $prizeAwardee['full_name'],
                        'rank' => $prizeAwardee['rank'],
                        'award' => $award,
                        'is_posthumous' => $prizeAwardee['is_posthumous'],
                    ];
                }

                continue;
            }

            $awardee = $this->parseAwardee(
                $awardeeText,
                $isHonoraryTitleSection ? ($honoraryTitle ?? $award) : $award,
            );

            if ($awardee !== null) {
                if ($awardPosthumous) {
                    $awardee['is_posthumous'] = true;
                }

                $awardees[] = $awardee;
            }
        }

        return $awardees;
    }

    /**
     * Read the text blocks of the decree in the order the page writes them.
     *
     * The page wraps the body in the "document_full" containers, and a decree writes its
     * blocks either as paragraphs or, as the decree about the prizes for the young
     * scientists of 2025 does, as plain blocks among the paragraphs, so every child of
     * the container is read instead of the paragraphs alone.
     *
     * @return list<string>
     */
    private function readBlocks(Element $articleBody): array
    {
        $blocks = [];
        foreach ($articleBody->querySelectorAll('.document_full') as $container) {
            $this->readContainerChildren($container, $blocks);
        }
        if ($blocks !== []) {
            return $blocks;
        }
        foreach ($articleBody->querySelectorAll('p') as $paragraph) {
            $this->appendBlockText($blocks, $paragraph);
        }

        return $blocks;
    }

    /**
     * Read the children of the decree container in document order.
     *
     * A decree wraps its headings and tables in plain blocks, and an old decree
     * sometimes leaves a container unclosed, which puts the rest of the decree inside
     * it, so a block that carries nested blocks is read recursively instead of having
     * the text of its tables glued into one paragraph.
     *
     * @param  list<string>  $blocks
     */
    private function readContainerChildren(Element $container, array &$blocks): void
    {
        foreach ($container->childNodes as $child) {
            if ($child->nodeName === '#text') {
                $this->appendPlainText($blocks, $child->textContent);

                continue;
            }
            if (! $child instanceof Element) {
                continue;
            }
            $nodeName = strtolower((string) $child->nodeName);
            if ($nodeName === 'table') {
                $this->appendTableRows($blocks, $child);

                continue;
            }
            if ($nodeName === 'br') {
                continue;
            }
            if ($child->querySelector('div, p, table, li, ul, ol') !== null) {
                $this->readContainerChildren($child, $blocks);

                continue;
            }
            $this->appendBlockText($blocks, $child);
        }
    }

    /**
     * Append the rows of the awardee table of a decree as separate blocks.
     *
     * The old decrees lay their awardees out in a table, where the name sits in the first
     * cell and the rank in the last one with the dash in a cell of its own, as in
     * "ВАНТУХА / Мирослава Михайловича / - / головного балетмейстера". The cells of a
     * row are joined into the line the other decrees write as a paragraph, so the row
     * goes through the same awardee parser.
     *
     * @param  list<string>  $blocks
     */
    private function appendTableRows(array &$blocks, Element $table): void
    {
        foreach ($table->querySelectorAll('tr') as $row) {
            $cellBlocks = [];
            foreach ($row->querySelectorAll('td, th') as $cell) {
                $parts = $this->extractCellBlocks($cell);
                if ($parts !== []) {
                    $cellBlocks[] = $parts;
                }
            }
            $rowCount = max(array_map(count(...), $cellBlocks) ?: [0]);
            // An old decree sometimes puts several awardees of the same award in one
            // table row, separated by a blank line in every cell, so the row is read
            // as several rows with the cells paired by their position.
            for ($index = 0; $index < $rowCount; $index++) {
                $cells = [];
                foreach ($cellBlocks as $parts) {
                    if (isset($parts[$index])) {
                        $cells[] = $parts[$index];
                    }
                }
                $text = Str::squish(implode(' ', $cells));
                if ($text !== '') {
                    $blocks[] = $text;
                }
            }
        }
    }

    /**
     * Read the blocks of one table cell, split apart where the cell puts a blank line.
     *
     * @return list<string>
     */
    private function extractCellBlocks(Element $cell): array
    {
        $raw = '';
        $this->appendTextWithBreaks($cell, $raw);
        $raw = $this->restoreHyphenatedBreaks($raw);
        $parts = preg_split('/(?:\x{0001}\s*){2,}/u', trim($raw)) ?: [];
        $blocks = [];
        foreach ($parts as $part) {
            $text = $this->finishTextWithBreaks($part);
            if ($text !== '') {
                $blocks[] = $text;
            }
        }

        return $blocks;
    }

    /**
     * Glue the line wraps that break a word or a compound surname back together.
     *
     * An old decree wraps a long word or a compound surname across a line break,
     * leaving a hyphen before "<br>", as in "сільськогоспо-<br>дарського" or
     * "МАКЕДОНСЬКІЙ-<br>МІНАЙЛЮК", so the break is glued back to the hyphen.
     */
    private function restoreHyphenatedBreaks(string $text): string
    {
        $text = (string) preg_replace('/[-\x{2010}\x{2011}]\s*\x{0001}\s*(?=\p{Ll})/u', '', $text);

        return (string) preg_replace('/[-\x{2010}\x{2011}]\s*\x{0001}\s*(?=\p{Lu})/u', '-', $text);
    }

    /**
     * Turn the remaining line breaks into spaces and squeeze the text.
     */
    private function finishTextWithBreaks(string $text): string
    {
        return Str::squish((string) preg_replace('/\x{0001}/u', ' ', $text));
    }

    /**
     * Read the text of an element keeping a marker at every line break.
     */
    private function appendTextWithBreaks(Element $element, string &$text): void
    {
        foreach ($element->childNodes as $child) {
            if ($child->nodeName === '#text') {
                $text .= $child->textContent;

                continue;
            }
            if (! $child instanceof Element) {
                continue;
            }
            if (strtolower((string) $child->nodeName) === 'br') {
                $text .= "\u{0001}";

                continue;
            }
            $text .= ' ';
            $this->appendTextWithBreaks($child, $text);
            $text .= ' ';
        }
    }

    /**
     * Append the text of the block, keeping its lines apart where they carry awardees.
     *
     * The site writes several awardees of one decree in a single paragraph separated by
     * line breaks, as in "БАБІЯ Олега Івановича - старшого лейтенанта<br />БАЛОВА Павла
     * Олександровича - &nbsp;майора<br />…", so a line break that starts a new awardee
     * line splits the paragraph into blocks.
     *
     * A decree also breaks a long awardee line in the middle, as in "… старшому науковому
     * співробітнику Інституту металофізики<br />ім. Г.В.Курдюмова", and such а
     * continuation carries no awardee, so it stays in the block з a space.
     *
     * @param  list<string>  $blocks
     */
    private function appendBlockText(array &$blocks, Element $block): void
    {
        $lines = [];
        $current = '';

        foreach ($block->childNodes as $child) {
            if (strtolower((string) $child->nodeName) === 'br') {
                $lines[] = $current;
                $current = '';

                continue;
            }

            $current .= $child->textContent;
        }

        $lines[] = $current;

        $blockLines = [];

        foreach ($lines as $line) {
            $text = Str::squish($line);
            if ($text === '') {
                continue;
            }

            // The old decrees write the awarding verb at the end of the preamble,
            // as in "... присвоїти почесні звання:", so the clause is cut out of
            // the preamble before it is read as a block of its own.
            $text = $this->extractAwardingClause($text) ?? $text;

            $startsAsAwardee = preg_match('/^[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]+\s+[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+/u', $text) === 1;
            $parts = $startsAsAwardee
                ? (preg_split(
                    '/(?<=[^\s,])\s+(?=[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]{2,}\s+[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+\s+[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+\s*['.self::DASH_CLASS.'])/u',
                    $text,
                    -1,
                    PREG_SPLIT_NO_EMPTY,
                ) ?: [$text])
                : [$text];
            foreach ($parts as $part) {
                $lastKey = array_key_last($blockLines);
                $startsAward = preg_match(self::AWARD_PARAGRAPH_PATTERN, $part) === 1
                    || $this->isHonoraryAwardingParagraph($part);
                $continuesHonoraryHeading = $lastKey !== null
                    && $this->isHonoraryTitleHeading($blockLines[$lastKey])
                    && $this->isHonoraryTitleHeading($part);
                if ($lastKey !== null && ! $startsAward && ! $this->startsAwardeeLine($part)
                    && (! $this->isHonoraryTitleHeading($part) || $continuesHonoraryHeading)) {
                    $blockLines[$lastKey] .= ' '.$part;

                    continue;
                }
                $blockLines[] = $part;
            }
        }
        foreach ($blockLines as $text) {
            $blocks[] = $text;
        }
    }

    /**
     * Append a plain text node of the old decree markup as a block of its own.
     *
     * @param  list<string>  $blocks
     */
    private function appendPlainText(array &$blocks, string $text): void
    {
        $text = Str::squish($text);

        if ($text === '') {
            return;
        }

        $blocks[] = $this->extractAwardingClause($text) ?? $text;
    }

    /**
     * Cut the awarding clause out of the preamble it ends with.
     *
     * A preamble that carries the verb itself, as in "За ... присвоїти почесні звання:",
     * is read as the awarding paragraph, so that the awardees that follow belong to an
     * award instead of being dropped.
     */
    private function extractAwardingClause(string $text): ?string
    {
        if (preg_match(self::AWARD_PARAGRAPH_PATTERN, $text) === 1) {
            return $text;
        }

        if (preg_match('/постановляю\s*:?\s*(?<clause>(?:Нагородити|Присвоїти|Присудити)\s+.+)$/ui', $text, $matches) === 1) {
            return trim($matches['clause']);
        }

        if (preg_match('/^За\s+/ui', $text) === 1
            && preg_match('/(?<![\p{L}])(?<clause>(?:Нагородити|Присвоїти|Присудити)\s+.+)$/ui', $text, $matches) === 1
        ) {
            return trim($matches['clause']);
        }

        return null;
    }

    /**
     * Tell whether the line starts with an awardee name and carries a rank behind a dash.
     *
     * A sentence that continues an awardee line broken through "<br />" carries no rank
     * of its own, so it is joined back to the line above instead of being read as an
     * awardee of its own.
     */
    private function startsAwardeeLine(string $text): bool
    {
        $text = $this->normalizeLookalikes($text);
        if (preg_match('/^[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]+(?:\s+(?:і|та)\s+[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]+)*(?:\s*[–—−-]\s*[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]+)?\s+[А-ЯІЇЄҐ]/u', $text) !== 1) {
            return false;
        }

        return preg_match(self::AWARDEE_DASH_PATTERN, $text) === 1
            || $this->splitAwardeeWithoutDash($text) !== null;
    }

    /**
     * Fix the Latin letters and digits the site mistypes in place of Cyrillic lookalikes
     * inside names, as in "МУШТУ Андр1я" or "ЛOMA3I".
     *
     * A token is rewritten only when it already carries a Cyrillic letter, so genuine
     * Latin words and Roman numerals stay as they are.
     */
    private function normalizeLookalikes(string $text): string
    {
        $text = (string) preg_replace('/(?<![A-Za-z])C(?=[А-ЯІЇЄҐа-яіїєґ])/u', 'С', $text);
        /** @var array<string, string> $lookalikes */
        static $lookalikes = [
            'A' => 'А', 'B' => 'В', 'C' => 'С', 'E' => 'Е', 'H' => 'Н', 'I' => 'І', 'K' => 'К',
            'M' => 'М', 'O' => 'О', 'P' => 'Р', 'T' => 'Т', 'X' => 'Х', 'Y' => 'У', 'L' => 'І',
            'a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'h' => 'н', 'i' => 'і', 'k' => 'к',
            'm' => 'м', 'o' => 'о', 'p' => 'р', 't' => 'т', 'x' => 'х', 'y' => 'у', 'u' => 'у',
            'l' => 'і',
            '0' => 'о', '1' => 'і', '3' => 'з',
        ];

        return (string) preg_replace_callback(
            '/\S+/u',
            static function (array $matches) use ($lookalikes): string {
                $token = $matches[0];
                if (preg_match('/[А-ЯІЇЄҐа-яіїєґ]/u', $token) !== 1) {
                    return $token;
                }

                return strtr($token, $lookalikes);
            },
            $text,
        );
    }

    /**
     * Read the paragraph that opens with the awarding verb.
     *
     * The award usually takes the whole paragraph and leaves the awardees to the
     * paragraphs below it, but the decrees about the Hero of Ukraine title often
     * carry the award and its single awardee in one paragraph.
     *
     * @return array{award: string, awardee: string|null, all_posthumous: bool}|null
     */
    private function parseAwardParagraph(
        string $text,
        ?string $prizeAwardName = null,
        bool $isBeforeStateAwardsLaw = false,
    ): ?array {
        if (preg_match(self::AWARD_PARAGRAPH_PATTERN, $text, $matches) !== 1) {
            return null;
        }

        // A state prize is conferred with its own verb, and the paragraph that confers it
        // may open the list of its laureates itself, so the title of the prize is cut off
        // the text the laureates are read from.
        if (mb_strtolower($matches['verb']) === mb_strtolower(self::PRIZE_AWARD_VERB)) {
            return [
                'award' => $prizeAwardName ?? $this->parsePrizeAwardName($matches['award']),
                'awardee' => $this->stripPrizeDesignation($text),
                'all_posthumous' => false,
            ];
        }

        $reversedAward = $this->splitReversedAwardSentence((string) $matches['award']);
        if ($reversedAward !== null) {
            return $reversedAward;
        }
        // An honorary title paragraph may quote an all-caps title that looks like an
        // inline awardee, so the honorary title is read before the inline split.
        $honoraryParagraph = $this->parseHonoraryAwardParagraph((string) $matches['award'], $isBeforeStateAwardsLaw);
        if ($honoraryParagraph !== null) {
            return $honoraryParagraph;
        }
        $inline = $this->splitInlineAwardee($matches['award']);
        $awardName = $inline === null ? $text : $inline['award'];
        $awardee = $inline['awardee'] ?? null;
        $allPosthumous = false;
        if (preg_match('/\s*\(посмертно\)\s*$/u', $awardName, $marker) === 1) {
            $awardName = rtrim(substr($awardName, 0, -strlen($marker[0])));
            $allPosthumous = true;
            if ($awardee !== null && preg_match('/\(посмертно\)/u', $awardee) !== 1) {
                $awardee .= ' (посмертно)';
            }
        }

        return [
            'award' => $this->normalizeAwardName($awardName),
            'awardee' => $awardee,
            'all_posthumous' => $allPosthumous,
        ];
    }

    /**
     * Read the award name of a state prize out of the awarding paragraph.
     */
    private function parsePrizeAwardName(string $awardText): string
    {
        $award = Str::squish((string) preg_replace(self::AWARD_VERB_PATTERN, '', $awardText));
        $award = (string) preg_replace('/\s+\d{4}\s+року.*$/u', '', $award);
        $award = trim($award, " \t\n\r\0\x0B:;,.");

        return $this->normalizePrizeAwardName($award);
    }

    /**
     * Read the name of the state prize the decree confers from its description.
     */
    private function resolvePrizeAwardName(HTMLDocument $document): string
    {
        $description = trim((string) $document->querySelector('meta[name="description"]')?->getAttribute('content'));

        if ($description === '') {
            $description = trim((string) $document->querySelector('.short_desc p')?->textContent);
        }

        $description = Str::squish(str_replace("\u{200B}", '', $description));

        if (preg_match('/^Про\s+присудження\s+(?<award>.+)$/ui', $description, $matches) !== 1) {
            $description = Str::squish((string) preg_replace('/^[^\p{L}]*ПРО\s+ПРИСУДЖЕННЯ/iu', '', $description));

            return $this->normalizePrizeAwardName(
                (string) preg_replace('/\s+\d{4}\s+року$/u', '', trim($description))
            );
        }

        $award = (string) preg_replace('/\s+\d{4}\s+року$/u', '', trim($matches['award']));

        return $this->normalizePrizeAwardName($award);
    }

    /**
     * Normalise the name of a state prize to the singular official wording.
     */
    private function normalizePrizeAwardName(string $award): string
    {
        $award = str_replace(
            ['Державних премій', 'Державної премії', 'Національної премії'],
            ['Державна премія', 'Державна премія', 'Національна премія'],
            Str::squish($award),
        );

        return trim($award, " \t\n\r\0\x0B:;,.");
    }

    /**
     * Read a sentence the old decree writes with the award behind the awardee.
     *
     * Some old decrees put the awardee first, as in "Нагородити ТЮРІНА Володимира
     * Миколайовича - рядового Прикордонних військ України, орденом "За мужність"
     * III ступеня", so the person and the award are read from opposite ends.
     *
     * @return array{award: string, awardee: string|null, all_posthumous: bool}|null
     */
    private function splitReversedAwardSentence(string $awardText): ?array
    {
        $text = trim($awardText);
        if (preg_match('/^(?:орден|медал|відзнак|почесн|звання|премі)/iu', $text) === 1) {
            return null;
        }
        $pattern = '/^(?<person>.+?)(?:,\s*|\s+-\s+|,\s*-\s+)(?<award>(?:орден|медал|відзнак|почесн)\p{L}.*)$/ui';
        if (preg_match($pattern, $text, $matches) !== 1) {
            return null;
        }
        $award = trim($matches['award']);
        $allPosthumous = false;
        if (preg_match('/\s*\(посмертно\)\s*\.?$/u', $award, $marker) === 1) {
            $award = rtrim(substr($award, 0, -strlen($marker[0])));
            $allPosthumous = true;
        }
        if (! $this->looksLikeAwardPrefix($award)) {
            return null;
        }

        return [
            'award' => $this->normalizeAwardName($award),
            'awardee' => trim($matches['person']),
            'all_posthumous' => $allPosthumous,
        ];
    }

    /**
     * Read an awarding paragraph that confers honorary titles, including an awardee
     * the same sentence names after the quoted title.
     *
     * @return array{award: string, awardee: string|null, all_posthumous: bool}|null
     */
    private function parseHonoraryAwardParagraph(string $awardText, bool $isBeforeStateAwardsLaw = false): ?array
    {
        $text = Str::squish($awardText);
        if (preg_match('/^почесн\p{L}*\s+зван\p{L}*\s*/iu', $text, $matches) !== 1) {
            return null;
        }
        $remainder = trim(mb_substr($text, mb_strlen($matches[0])));
        $remainder = ltrim($remainder, " \t\n\r\0\x0B:");
        if ($remainder === '') {
            return [
                'award' => self::HONORARY_TITLE_MARKER,
                'awardee' => null,
                'all_posthumous' => false,
            ];
        }
        if (preg_match('/^Герой\s+України(?:\s+з\s+врученням\s+ордена\s+(?:Держави|«Золота Зірка»|Золота Зірка)(?:\s+[IVXІ]+)?)?\s*/ui', $remainder, $hero) === 1) {
            $rest = trim(substr($remainder, strlen($hero[0])));

            return [
                'award' => self::HERO_OF_UKRAINE_AWARD,
                'awardee' => $rest === '' ? null : $rest,
                'all_posthumous' => false,
            ];
        }
        if (preg_match('/^["«“„](?<title>[^"»“”„]+)["»“”„]\s*(?<rest>.*)$/u', $remainder, $quoted) === 1) {
            $rest = trim($quoted['rest']);

            return [
                'award' => $this->awardNameNormalizer->honoraryTitle(
                    $this->normalizeHonoraryTitleName($quoted['title']),
                    $isBeforeStateAwardsLaw,
                ),
                'awardee' => $rest === '' ? null : $rest,
                'all_posthumous' => false,
            ];
        }

        return [
            'award' => $this->awardNameNormalizer->honoraryTitle(
                $this->normalizeHonoraryTitleName($remainder),
                $isBeforeStateAwardsLaw,
            ),
            'awardee' => null,
            'all_posthumous' => false,
        ];
    }

    /**
     * Tell whether the awarding paragraph opens the list of honorary titles.
     */
    private function isHonoraryAwardingParagraph(string $text): bool
    {
        return preg_match('/^(?:\d+\.\s*)?Присвоїти\s+почесн\p{L}*\s+зван\p{L}*/iu', $text) === 1;
    }

    /**
     * Normalise the spelling and the casing of an honorary title.
     */
    private function normalizeHonoraryTitleName(string $raw): string
    {
        $name = $this->stripHonoraryTitleQuotes($raw);
        $name = trim($name, " \t\n\r\0\x0B:;,.");
        $name = (string) preg_replace('/[’ʼ`‘]/u', "'", $name);
        $name = mb_strtolower(Str::squish($name));
        $name = self::HONORARY_TITLE_ALIASES[$name] ?? $name;

        if ($name === 'мати-героїня') {
            return 'Мати-героїня';
        }

        $name = (string) preg_replace('/ україни$/u', ' України', $name);

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    /**
     * Strip the quotation marks a decree wraps around an honorary title.
     */
    private function stripHonoraryTitleQuotes(string $text): string
    {
        $text = str_replace(['«', '»', '“', '”', '„', '‟'], '"', trim($text));
        $text = (string) preg_replace('/^["\'‘’`\s]+|["\'‘’`\s]+$/u', '', $text);

        return trim($text);
    }

    /**
     * Join the paragraphs that continue the award name to the award.
     *
     * A decree may write the award name in two paragraphs, as in
     * `Нагородити відзнакою Президента України` followed by
     * `"Національна легенда України"`. The continuing paragraph is joined to the
     * award and skipped, so that it never passes for an awardee line.
     *
     * The honorary titles are left alone: a decree that confers them writes every
     * title in quotes on a line of its own, and the system records all of them
     * under the single award.
     *
     * @param  list<string>  $blocks
     * @return array{0: string, 1: int} the award name and the index of its last block
     */
    private function joinAwardContinuation(string $award, array $blocks, int $index): array
    {
        if ($award === self::HONORARY_TITLE_MARKER || preg_match(self::AWARD_QUOTE_PATTERN, $award) === 1) {
            return [$award, $index];
        }

        while (
            isset($blocks[$index + 1])
            && preg_match(self::AWARD_CONTINUATION_PATTERN, $blocks[$index + 1]) === 1
        ) {
            $award .= ' '.$blocks[++$index];
        }

        return [$this->normalizeAwardName($award), $index];
    }

    /**
     * Tell whether the paragraph names one of the honorary titles of the decree.
     *
     * The system records every honorary title under the single honorary title award,
     * so the title line only has to be kept from passing for an awardee.
     */
    private function isHonoraryTitleHeading(string $text): bool
    {
        $text = trim($text);

        if (preg_match('/^(?:\d+\.\s*)?(?:Присвоїти|Нагородити|Присудити|Установити|Президент|ПОСТАНОВЛЯЮ|постановляю)(?!\p{L})/iu', $text) === 1) {
            return false;
        }

        if (preg_match(self::HONORARY_TITLE_HEADING_PATTERN, $text) === 1) {
            return true;
        }

        return preg_match('/\p{Ll}/u', $text) === 0
            && preg_match('/[А-ЯІЇЄҐ]/u', $text) === 1
            && preg_match('/\s/u', $text) === 1
            && preg_match('/^[А-ЯІЇЄҐ’\'ʼ`"“”„‟.\-–—\s]+$/u', $text) === 1;
    }

    /**
     * Split the sentence that carries both the award and its single awardee.
     *
     * @return array{award: string, awardee: string}|null
     */
    private function splitInlineAwardee(string $awardText): ?array
    {
        $fallbacks = [
            $this->splitInlineAwardeeByTokens($awardText),
            $this->splitInlineParenthesizedName($awardText),
            $this->splitInlineAwardeeWithoutDash($awardText),
        ];
        foreach ($fallbacks as $fallback) {
            if ($fallback !== null) {
                return $fallback;
            }
        }
        foreach ([self::INLINE_AWARDEE_PATTERN, self::INLINE_GIVEN_NAME_FIRST_PATTERN] as $pattern) {
            if (preg_match($pattern, $awardText, $matches) !== 1) {
                continue;
            }
            if ($this->isSplitInsideQuotes($matches['award'])) {
                continue;
            }

            return [
                'award' => $matches['award'],
                'awardee' => $matches['awardee'],
            ];
        }

        return null;
    }

    /**
     * Split an awarding sentence whose awardee is written with a title or a Roman numeral
     * that the generic name patterns do not cover.
     *
     * The old decrees name foreign officials and church leaders in the same sentence as the
     * award, as in "Нагородити орденом За заслуги І ступеня Його Високоповажність шейха
     * Халіфу бін Заїда Аль Нагаяна - Президента Об'єднаних Арабських Еміратів", so every
     * word boundary is tried as the start of the awardee until the tail splits into a
     * plausible name and its rank.
     *
     * @return array{award: string, awardee: string}|null
     */
    private function splitInlineAwardeeByTokens(string $awardText): ?array
    {
        $trimmed = trim($awardText);
        $tokens = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_OFFSET_CAPTURE);
        if (! is_array($tokens) || count($tokens) < 3) {
            return null;
        }
        $fallback = null;
        foreach ($tokens as $index => [$token, $offset]) {
            if ($index === 0) {
                continue;
            }
            $awardPart = trim(substr($trimmed, 0, $offset));
            if (! $this->looksLikeAwardPrefix($awardPart)) {
                continue;
            }
            $givenBefore = null;
            if ($index >= 2) {
                [$previousToken, $previousOffset] = $tokens[$index - 1];
                if (preg_match('/^[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]{2,}$/u', $previousToken) === 1) {
                    $beforeGiven = trim(substr($trimmed, 0, $previousOffset));
                    if ($this->looksLikeAwardPrefix($beforeGiven)
                        && (preg_match('/ступен(?:я|ів)\s*$/ui', $beforeGiven) === 1
                            || preg_match('/[»"”]\s*$/u', $beforeGiven) === 1)
                    ) {
                        $givenBefore = $previousToken;
                        $awardPart = $beforeGiven;
                    }
                }
            }
            $suffix = trim(substr($trimmed, $offset));
            if (preg_match('/['.self::DASH_CLASS.']/u', $suffix) !== 1) {
                continue;
            }
            $split = $this->splitAwardee($suffix);
            if ($split === null || $split['rank'] === '') {
                continue;
            }
            $rankBefore = '';
            if (preg_match('/^(?<award>.+?\sступен(?:я|ів))\s+(?<rank>.+)$/ui', $awardPart, $parts) === 1) {
                $awardPart = trim($parts['award']);
                $rankBefore = trim($this->stripHonorific($parts['rank']));
            }
            $name = trim($this->stripHonorific($split['full_name']));
            if ($givenBefore !== null) {
                $name = $givenBefore.' '.$name;
            }
            if ($name === '' || ! $this->looksLikePersonName($name)) {
                continue;
            }
            $rank = trim((string) implode(', ', array_filter([
                $rankBefore,
                trim($this->stripHonorific($split['rank'])),
            ])), ' ,');
            $marker = $split['is_posthumous'] !== '' ? ' (посмертно)' : '';
            $candidate = [
                'award' => $awardPart,
                'awardee' => $name.$marker.' - '.$rank,
            ];
            $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($words) < 2) {
                continue;
            }
            $firstWord = $words[0];
            if (mb_strtoupper($firstWord) === $firstWord && preg_match('/[А-ЯІЇЄҐ]/u', $firstWord) === 1) {
                return $candidate;
            }
            $fallback ??= $candidate;
        }

        return $fallback;
    }

    /**
     * Split a sentence that names the rank of its single awardee before the name, as in
     * "Присвоїти звання Герой України з врученням ордена Держави Предстоятелю ... ВОЛОДИМИРУ
     * (САБОДАНУ Віктору Маркіяновичу)".
     *
     * @return array{award: string, awardee: string}|null
     */
    private function splitInlineParenthesizedName(string $awardText): ?array
    {
        $leader = '(?:Предстоятел|предстоятел|Митрополит|митрополит|Католикос|католикос|Патріарх|патріарх|Архієпископ|архієпископ|Єпископ|єпископ)\p{L}*(?:-\p{L}+)*';
        if (preg_match('/^(?<award>.+?)\s+(?<rank>'.$leader.'\s+.*?)\s+(?<full_name>[А-ЯІЇЄҐ][\p{L}’\'ʼ`-]+(?:\s+[IVXІ]+)?\s*\([^)]+\))\s*\.?$/u', trim($awardText), $matches) !== 1) {
            return null;
        }
        $beforeName = trim($matches['award'].' '.$matches['rank']);
        $award = trim($matches['award']);
        $rank = trim($matches['rank']);
        if (preg_match('/^(?<award>.+?\sступен(?:я|ів))\s+(?<rank>.+)$/ui', $beforeName, $parts) === 1) {
            $award = trim($parts['award']);
            $rank = trim($parts['rank']);
        }
        if (! $this->looksLikeAwardPrefix($award)) {
            return null;
        }
        $fullName = trim($this->stripHonorific($matches['full_name']));
        if ($fullName === '' || $rank === '') {
            return null;
        }

        return [
            'award' => $award,
            'awardee' => $fullName.' - '.$rank,
        ];
    }

    /**
     * Split a sentence that names the rank before its single awardee without a dash.
     *
     * The old decrees write some single-awardee clauses as one sentence, as in
     * "Нагородити орденом ... І ступеня альпініста ТЕРЗИУЛА Владислава Олександровича
     * (посмертно)", where the rank precedes the name and no dash separates them.
     *
     * @return array{award: string, awardee: string}|null
     */
    private function splitInlineAwardeeWithoutDash(string $awardText): ?array
    {
        $text = trim((string) preg_replace('/\.$/u', '', trim($awardText)));
        $isPosthumous = preg_match('/\s*\(посмертно\)/u', $text) === 1;
        $text = trim((string) preg_replace('/\s*\(посмертно\)/u', ' ', $text));
        $before = '';
        $fullName = '';
        // The surname first, as in "ТЕРЗИУЛА Владислава Олександровича".
        if (preg_match('/^(?<before>.+?)\s+(?<surname>[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]{2,})\s+(?<given>[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+)(?:\s+(?<patronymic>[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+))?(?<tail>.*)$/u', $text, $matches) === 1) {
            $before = trim($matches['before']);
            $tail = trim($matches['tail']);
            $alternative = '';
            if (str_starts_with($tail, '(') && preg_match('/^\([^)]*\)/u', $tail, $alt) === 1) {
                $alternative = $alt[0];
                $tail = trim(ltrim(substr($tail, strlen($alt[0])), ', '));
            }
            $rankAfter = trim(ltrim($tail, ', '));
            if ($rankAfter !== '' && ! str_contains($rankAfter, ' ') && preg_match('/^\p{Lu}/u', $rankAfter) === 1) {
                return null;
            }
            $patronymic = $matches['patronymic'];
            $fullName = trim($matches['surname'].' '.$matches['given'].(
                $patronymic !== '' ? ' '.$patronymic : ''
            ).($alternative !== '' ? ' '.$alternative : ''));
        } elseif (preg_match('/^(?<before>.+?)\s+(?<given>[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+)\s+(?<surname>[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]{2,})(?<tail>.*)$/u', $text, $matches) === 1) {
            // The given name first, as in "Маркіяна ПРИПХАНА, громадського діяча".
            $before = trim($matches['before']);
            $tail = trim($matches['tail']);
            $alternative = '';
            if (str_starts_with($tail, '(') && preg_match('/^\([^)]*\)/u', $tail, $alt) === 1) {
                $alternative = $alt[0];
                $tail = trim(ltrim(substr($tail, strlen($alt[0])), ', '));
            }
            $rankAfter = trim(ltrim($tail, ', -'));
            $fullName = trim($matches['given'].' '.$matches['surname'].($alternative !== '' ? ' '.$alternative : ''));
        } else {
            // The name in capitals at the end, as in "члена Парламенту ... КІМ ЯНГ ДЖИНА".
            $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $nameWords = [];
            while ($words !== [] && count($nameWords) < 4) {
                $last = end($words);
                if (preg_match('/^[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]{1,}$/u', (string) $last) !== 1) {
                    break;
                }
                array_unshift($nameWords, (string) array_pop($words));
            }
            if ($nameWords === [] || $words === []) {
                return null;
            }
            $before = trim(implode(' ', $words));
            $fullName = implode(' ', $nameWords);
            $rankAfter = '';
        }
        if (! $this->looksLikeAwardPrefix($before)) {
            return null;
        }
        [$award, $rankBefore] = $this->splitAwardAndRankBefore($before);
        if (! $this->looksLikeAwardPrefix($award)) {
            return null;
        }
        if ($fullName === '' || ! $this->looksLikePersonName($fullName)) {
            return null;
        }
        $rank = trim((string) implode(', ', array_filter([$rankBefore, $rankAfter])), ' ,');
        $marker = $isPosthumous ? ' (посмертно)' : '';

        return [
            'award' => $award,
            'awardee' => $rank === '' ? $fullName.$marker : $fullName.$marker.' - '.$rank,
        ];
    }

    /**
     * Split the award and the rank that precedes the awardee in one sentence.
     *
     * @return array{0: string, 1: string} the award name and the rank before the awardee
     */
    private function splitAwardAndRankBefore(string $before): array
    {
        if (preg_match('/^(?<award>.+?\sступен(?:я|ів))\s+(?<rank>.+)$/ui', $before, $parts) === 1) {
            return [trim($parts['award']), trim($parts['rank'])];
        }
        if (preg_match('/^(?<award>.+?[»"”])\s+(?<rank>\p{Ll}.*)$/u', $before, $parts) === 1) {
            return [trim($parts['award']), trim($parts['rank'])];
        }

        return [$before, ''];
    }

    /**
     * Normalise the spelling of an awardee name before it is stored.
     */
    private function normalizePersonName(string $name): string
    {
        $name = $this->normalizeLookalikes($name);
        $name = (string) preg_replace('/\s*[–—−]\s*/u', '-', $name);
        $name = Str::convertCase(Str::squish($name), MB_CASE_TITLE);
        $name = (string) preg_replace("/['’ʼ`]+$/u", '', trim($name));
        $name = (string) preg_replace_callback(
            '/(?<=\.)[а-яіїєґ]/u',
            fn (array $match): string => mb_strtoupper($match[0]),
            $name,
        );
        $name = (string) preg_replace('/(?<=\p{L})\s+І\s+(?=[А-ЯІЇЄҐ])/u', ' і ', $name);

        return (string) preg_replace_callback(
            '/(?<!\p{L})(?:[IiVvXx]{2,5}|[Іі][ІіIiVvXx]{1,5}|[IiVvXx][Іі][IiVvXxІі]*)(?!\p{L})/u',
            fn (array $match): string => mb_strtoupper($match[0]),
            $name
        );
    }

    /**
     * Tell whether the text that stands before the awardee names an award.
     */
    private function looksLikeAwardPrefix(string $award): bool
    {
        if (preg_match('/^(?:орден|медал|відзнак|звання|почесн|премі)/iu', $award) !== 1) {
            return false;
        }
        if ($this->isSplitInsideQuotes($award)) {
            return false;
        }
        if (preg_match('/(?:^|\s)(?:орденом|ордена|медаллю|відзнакою|званням|звання)$/iu', $award) === 1) {
            return false;
        }

        return preg_match('/(?:^|\s)(?:Данила|Богдана|Ярослава|князя|княгині|Володимира|Ольги|Хмельницького)$/u', $award) !== 1;
    }

    /**
     * Tell whether the text looks like the name of a person rather than a fragment of an award.
     */
    private function looksLikePersonName(string $name): bool
    {
        $name = trim((string) preg_replace(self::NAME_POSTHUMOUS_PATTERN, '', trim($name)));
        $name = $this->normalizeLookalikes($this->stripHonorific($name));
        $name = (string) preg_replace('/\s*[–—−]\s*/u', '-', $name);
        if ($name === '') {
            return false;
        }
        $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($words)) {
            return false;
        }
        if (count($words) === 1) {
            return preg_match('/^[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]+$/u', $words[0]) === 1;
        }
        $maxWords = str_contains($name, '(') ? 7 : 6;
        if (count($words) > $maxWords) {
            return false;
        }
        $particles = ['фон', 'дер', 'де', 'ла', 'ле', 'ван', 'аль', 'бін', 'ель', 'ібн', 'огли', 'оглу', 'шейх', 'шейха', 'пана', 'пан', 'принца', 'принц', 'да', 'до', 'і', 'та'];
        foreach ($words as $word) {
            $clean = trim($word, '()');
            if ($clean === '') {
                return false;
            }
            if (preg_match('/^(?:[IVXІ]+|[А-ЯІЇЄҐ]\.(?:[А-ЯІЇЄҐ][\p{L}’\'ʼ`´-]*)?|[А-ЯІЇЄҐ][\p{L}’\'ʼ`´-]*)$/u', $clean) === 1) {
                continue;
            }
            if (in_array(mb_strtolower($clean), $particles, true)) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * Drop the honorific title the decree puts before the name of a foreign official or a church leader.
     */
    private function stripHonorific(string $name): string
    {
        $name = (string) preg_replace(
            '/^(?:(?:Його|Її|Їх)\s+(?:Королівську\s+(?:Високість|Величність)|Імператорську\s+Величність|Високоповажність|Високопреосвященство|Високопреосвященність|Преосвященство|Святість|Еміненцію|Величність|Високість)\s+)+(?:(?:шейха|шейх|пана|пан|принца|принц)\s+)?/iu',
            '',
            trim($name)
        );

        return trim((string) preg_replace('/^(?:шейха|шейх|пана|пан|принца|принц)\s+/iu', '', $name));
    }

    /**
     * Tell whether the split left the award in the middle of a quoted name.
     *
     * The decrees that award honorary titles keep the title in quotes, as in
     * `Присвоїти почесне звання «ЗАСЛУЖЕНИЙ ЛІКАР УКРАЇНИ»`, so an award that ends
     * on an opening quote marks that title rather than an awardee.
     *
     * A decree that simply wrote the wrong closing quote, as in
     * `ордена “Золота Зірка“ ДМИТРУКУ Олегу Володимировичу`, keeps an even number
     * of the quotes behind the split, so it still passes.
     */
    private function isSplitInsideQuotes(string $award): bool
    {
        $lastCharacter = mb_substr($award, -1);

        if (! in_array($lastCharacter, ['«', '“', '„', '"'], true)) {
            return false;
        }

        return mb_substr_count($award, $lastCharacter) % 2 === 1;
    }

    /**
     * @return array{full_name: string, rank: string, award: string, is_posthumous: bool}|null
     */
    private function parseAwardee(string $text, string $award): ?array
    {
        $withoutTrailingMarker = (string) preg_replace(self::TRAILING_POSTHUMOUS_PATTERN, '', $text);
        $isPosthumous = $withoutTrailingMarker !== $text;
        $text = Str::squish($withoutTrailingMarker);
        $split = $this->splitAwardee($text);
        if ($split === null) {
            $nameOnly = trim((string) preg_replace('/\s*\(посмертно\)\s*\.?$/u', '', $text));
            if (preg_match('/^[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]{2,}\s+[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+(?:\s+[А-ЯІЇЄҐ][а-яіїєґ’\'ʼ`-]+)?\.?$/u', $nameOnly) !== 1) {
                return null;
            }

            return [
                'full_name' => $this->normalizePersonName($nameOnly),
                'rank' => '',
                'award' => $award,
                'is_posthumous' => $isPosthumous,
            ];
        }
        $rank = $split['rank'];
        $rankPosthumous = false;
        // Some old decrees write the marker inside the rank, as in "Набат" (посмертно), м.Київ,
        // so it is taken out of the rank and still marks the award as posthumous.
        if (preg_match('/\(посмертно\)/u', $rank) === 1) {
            $rankPosthumous = true;
            $rank = (string) preg_replace('/\s*\(посмертно\)\s*/u', ' ', $rank);
        }

        return [
            'full_name' => $this->normalizePersonName($split['full_name']),
            'rank' => $this->fixBrokenHyphenation(Str::squish(rtrim($rank, ' .'))),
            'award' => $award,
            'is_posthumous' => $isPosthumous || $rankPosthumous || $split['is_posthumous'] !== '',
        ];
    }

    /**
     * Restore the words the old decrees split with a hyphen across a line wrap.
     *
     * The old decrees often keep the hyphen of a line wrap inside the text, as in
     * "акціонер-ного" or "сільськогосподар-ського", and sometimes leave a space
     * behind it, as in "музично- драматичного". The surname-like compounds keep their
     * hyphen, so only the breaks before a word ending and the known mistyped compounds
     * are joined.
     */
    private function fixBrokenHyphenation(string $text): string
    {
        $text = (string) preg_replace('/(?<=\p{L})[-\x{2010}\x{2011}]\s+(?=\p{Ll})/u', '-', $text);
        $text = (string) preg_replace(
            '/(?<=\p{L})[-\x{2010}\x{2011}]\s*(?=(?:ськ|цьк|зьк|ного|ному|них|ної|ній|ними|чого|чому|чих|чим|ться|ння|ованого|ованої|ований)\p{L}*)/u',
            '',
            $text,
        );

        return str_replace(
            ['сільсько-господар', 'Сільсько-господар', 'красно-перекоп', 'Красно-перекоп'],
            ['сільськогосподар', 'Сільськогосподар', 'красноперекоп', 'Красноперекоп'],
            $text,
        );
    }

    /**
     * Split the line that carries the awardee into the name and the rank.
     *
     * The separator is the first dash of the line that may separate a name from a rank.
     * Searching for a phrase dash first would cut the line on a dash typed inside the
     * rank, as in "народного депутата I – IV скликань", and hand the tail of the rank to
     * the name.
     *
     * @return array{full_name: string, rank: string, is_posthumous: string}|null
     */
    private function splitAwardee(string $text): ?array
    {
        if (preg_match_all(self::AWARDEE_DASH_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return $this->splitAwardeeWithoutDash($text);
        }
        foreach ($matches[0] as [$dash, $position]) {
            $name = rtrim(substr($text, 0, $position));
            $rank = trim(substr($text, $position + strlen($dash)));
            if ($name === '' || $rank === '') {
                continue;
            }
            $isPosthumous = '';
            if (preg_match(self::NAME_POSTHUMOUS_PATTERN, $name, $marker) === 1) {
                $isPosthumous = $marker['is_posthumous'];
                $name = rtrim(substr($name, 0, -strlen($marker[0])));
            }
            if ($name === '' || ! $this->looksLikePersonName($name)) {
                continue;
            }

            return [
                'full_name' => $this->stripHonorific($name),
                'rank' => $rank,
                'is_posthumous' => $isPosthumous,
            ];
        }

        return $this->splitAwardeeWithoutDash($text);
    }

    /**
     * Split an awardee line the decree wrote without the dash between the name and rank.
     *
     * The old decrees mistype the dash from time to time, as in "ФЕДОРЕНКО Олену
     * Антонівну директора комунального закладу", so the name is read as the leading
     * capitalized words and the rank starts at the first lowercase word behind them.
     *
     * @return array{full_name: string, rank: string, is_posthumous: string}|null
     */
    private function splitAwardeeWithoutDash(string $text): ?array
    {
        if (preg_match('/^(?<full_name>[А-ЯІЇЄҐ][А-ЯІЇЄҐ’\'ʼ`-]+(?:\s+[А-ЯІЇЄҐ][\p{L}’\'ʼ`-]*){1,2})\s+(?<rank>\p{Ll}.*)$/u', $text, $matches) !== 1) {
            return null;
        }

        return [
            'full_name' => $this->normalizeLookalikes($matches['full_name']),
            'rank' => trim($matches['rank']),
            'is_posthumous' => '',
        ];
    }

    /**
     * Read the laureates one block of a prize decree names.
     *
     * The decree follows its laureates with the size of the prize and with the signature
     * of the President, and writes the works the prizes were awarded for as blocks of
     * their own, so only a block that carries a name of a laureate yields anything.
     *
     * @return list<array{full_name: string, rank: string, is_posthumous: bool}>
     */
    private function parsePrizeEntry(string $text): array
    {
        if (preg_match(self::PRIZE_WORK_HEADING_PATTERN, $text) === 1) {
            return [];
        }

        $text = Str::squish((string) preg_replace(self::PRIZE_WORK_PATTERN, '', $text));
        $text = (string) preg_replace('/\s*\(посмертно\)\s*за(?!\p{L}).*$/u', ' (посмертно)', $text);

        [$text, $isPosthumous] = $this->stripPosthumousMarker($text);

        $text = trim($text, self::PRIZE_RANK_TRIM);

        $names = $this->matchPrizeNames($text);

        if ($names === []) {
            return [];
        }

        // The entry that opens with the name of its laureate keeps the rank behind the dash
        // with all of its commas, as in "ТОКОВОМУ Юрію Владиславовичу – докторові
        // фізико-математичних наук, директору Інституту прикладних проблем механіки і
        // математики ім. Я.С.Підстригача". The rank may name an institution in capitals,
        // so it is read whole instead of being searched for the names again.
        if ($names[0]['offset'] === 0) {
            $tail = substr($text, strlen($names[0]['full_name']));
            $rank = $this->splitPrizeRank($tail);
            if ($rank !== null && $this->matchPrizeNames($tail) === []) {
                return [$this->makePrizeAwardee($names[0]['full_name'], $rank, $isPosthumous)];
            }
        }

        return $this->parsePrizeNameList($text, $isPosthumous);
    }

    /**
     * Cut the title of the prize off the paragraph that confers it.
     *
     * The decree writes its laureates under the title of the prize, and a decree that approves one prize for a whole collective names them in the paragraph that confers
     * the prize itself, as in `Присудити Державну премію України імені Олександра
     * Довженка 2026 року творчому колективу – режисерці ЖУРБІ Ользі Миколаївні, …`.
     *
     * The title ends with the year of the prize, and the collective wording that follows
     * the title ends with the dash of its rank, so the text is cut at the farthest of
     * those boundaries that stands before the first laureate.
     */
    private function stripPrizeDesignation(string $text): string
    {
        $names = $this->matchPrizeNames($text);

        if ($names === []) {
            return '';
        }

        $prefix = substr($text, 0, $names[0]['offset']);

        if (preg_match('/премі/iu', $prefix) !== 1) {
            return $text;
        }

        $cut = 0;

        $patterns = ['/року(?!\p{L})/u', '/['.self::PHRASE_DASH_CLASS.']/u'];

        if (preg_match('/року(?!\p{L})/u', $prefix) !== 1) {
            $patterns[] = '/,/u';
        }

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $prefix, $matches, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            foreach ($matches[0] as $match) {
                $cut = max($cut, $match[1] + strlen($match[0]));
            }
        }

        return trim(substr($text, $cut), self::PRIZE_RANK_TRIM);
    }

    /**
     * Read the laureates of a block that lists several of them.
     *
     * A decree writes a whole collective in one block and names the rank of its laureates
     * either after their names, as in `ГАУК Тетяні Андріївні, ГРОЗОВСЬКІЙ Олені
     * Олегівні, кураторам виставки`, or before them, as in `режисерці ЖУРБІ Ользі
     * Миколаївні, оператору ЛЮБАРСЬКОМУ Михайлу Костянтиновичу`. A rank written after
     * several names belongs to all of them, so the names are kept until their rank is
     * read.
     *
     * @return list<array{full_name: string, rank: string, is_posthumous: bool}>
     */
    private function parsePrizeNameList(string $text, bool $isPosthumous): array
    {
        $awardees = [];
        /** @var list<array{full_name: string, is_posthumous: bool}> $pendingNames */
        $pendingNames = [];
        $pendingRank = '';
        foreach (explode(',', $text) as $segment) {
            [$segment, $isSegmentPosthumous] = $this->stripPosthumousMarker($segment);
            if ($segment === '') {
                continue;
            }
            $names = $this->filterPrizeNames($segment);
            if ($names === []) {
                $rank = $this->normalizePrizeRank($segment);
                if ($rank === '') {
                    continue;
                }
                if (preg_match('/^\p{Lu}/u', $rank) === 1 && ($pendingNames !== [] || $awardees !== [])) {
                    continue;
                }
                if (mb_strtolower(trim($rank, ' .;')) === 'посмертно') {
                    if ($pendingNames !== []) {
                        foreach ($pendingNames as $key => $pendingName) {
                            $pendingNames[$key]['is_posthumous'] = true;
                        }
                    } elseif ($awardees !== []) {
                        $lastKey = array_key_last($awardees);
                        $awardees[$lastKey]['is_posthumous'] = true;
                    }

                    continue;
                }
                if ($pendingNames !== []) {
                    foreach ($pendingNames as $pendingName) {
                        $awardees[] = $this->makePrizeAwardee(
                            $pendingName['full_name'],
                            $rank,
                            $isPosthumous || $pendingName['is_posthumous'] || $isSegmentPosthumous,
                        );
                    }
                    $pendingNames = [];
                    $pendingRank = '';

                    continue;
                }
                if ($awardees !== []) {
                    $lastKey = array_key_last($awardees);
                    $awardees[$lastKey]['rank'] = $this->joinRanks($awardees[$lastKey]['rank'], $rank);
                    if ($isPosthumous || $isSegmentPosthumous) {
                        $awardees[$lastKey]['is_posthumous'] = true;
                    }

                    continue;
                }
                $pendingRank = $this->joinRanks($pendingRank, $rank);

                continue;
            }
            $rankBeforeName = $this->normalizePrizeRank(substr($segment, 0, $names[0]['offset']));
            $leadingRank = $this->joinRanks($pendingRank, $rankBeforeName);
            $pendingRank = '';
            foreach ($names as $position => $name) {
                $nameEnd = $name['offset'] + strlen($name['full_name']);
                $nextOffset = $names[$position + 1]['offset'] ?? strlen($segment);
                $rawAfterName = substr($segment, $nameEnd, $nextOffset - $nameEnd);
                $afterNamePosthumous = $isSegmentPosthumous;
                if (preg_match('/^\s*\(посмертно\)/iu', $rawAfterName, $posthumousMatch) === 1) {
                    $afterNamePosthumous = true;
                    $rawAfterName = substr($rawAfterName, strlen($posthumousMatch[0]));
                }
                $rankAfterName = $this->cleanPrizeRank($rawAfterName);

                if (preg_match('/^\([^)]*\)$/u', $rankAfterName) === 1) {
                    $rankAfterName = '';
                }
                if (mb_strtolower(trim($rankAfterName, ' .;')) === 'посмертно') {
                    $afterNamePosthumous = true;
                    $rankAfterName = '';
                }
                $rank = $this->joinRanks($position === 0 ? $leadingRank : '', $rankAfterName);
                if ($rank === '') {
                    $pendingNames[] = [
                        'full_name' => $name['full_name'],
                        'is_posthumous' => $isPosthumous || $afterNamePosthumous,
                    ];

                    continue;
                }
                foreach ($pendingNames as $pendingName) {
                    $awardees[] = $this->makePrizeAwardee(
                        $pendingName['full_name'],
                        $rank,
                        $isPosthumous || $pendingName['is_posthumous'],
                    );
                }
                $pendingNames = [];
                $awardees[] = $this->makePrizeAwardee($name['full_name'], $rank, $isPosthumous || $afterNamePosthumous);
            }
        }
        foreach ($pendingNames as $pendingName) {
            $awardees[] = $this->makePrizeAwardee(
                $pendingName['full_name'],
                $pendingRank,
                $isPosthumous || $pendingName['is_posthumous'],
            );
        }

        return $awardees;
    }

    /**
     * Strip the marker of a posthumous award off the end of the text.
     *
     * The decrees that award prizes write the marker after the rank, as in "– кандидатові
     * біологічних наук (посмертно);", and the clause it closes ends with a semicolon
     * rather than with a period, so the punctuation is dropped before the marker is read.
     *
     * @return array{0: string, 1: bool} the text without the marker and whether it was there
     */
    private function stripPosthumousMarker(string $text): array
    {
        $text = trim(Str::squish($text), ' .;:');
        $withoutMarker = (string) preg_replace(self::TRAILING_POSTHUMOUS_PATTERN, '', $text);

        return [$withoutMarker, $withoutMarker !== $text];
    }

    /**
     * Read the rank that follows the name of the laureate behind a dash.
     *
     * The dash is whatever the person who typed the decree used, so the rank is read
     * behind any of its forms, however it is spaced.
     */
    private function splitPrizeRank(string $text): ?string
    {
        if (preg_match('/^\s*['.self::DASH_CLASS.']\s*(?<rank>.+)$/u', $text, $matches) !== 1) {
            return null;
        }

        $rank = $this->cleanPrizeRank($matches['rank']);

        return $rank === '' ? null : $rank;
    }

    /**
     * Strip the layout punctuation off the rank of a prize laureate.
     *
     * The dash is typed in several ways, so a decree leaves another form of it behind
     * sometimes, as in "- – полковнику", and every dash the rank opens with belongs to
     * the layout rather than to the rank.
     *
     * The hyphens are cleaned with the dashes: a rank never opens with one, because a
     * hyphen inside a word is preceded by that word.
     */
    private function cleanPrizeRank(string $text): string
    {
        $text = (string) preg_replace('/^['.self::DASH_CLASS.'\s]+/u', '', Str::squish($text));

        // The decree joins the laureates of one rank with a conjunction, as in "ІСАЄНКУ
        // Андрію Миколайовичу та ХОДОС Валерії Ігорівні, акторам".
        $text = (string) preg_replace('/^(?:та|і)(?:\s+|$)/u', '', $text);

        return trim($text, self::PRIZE_RANK_TRIM);
    }

    /**
     * Clean the text that names the rank rather than reads it out of the line.
     *
     * The decree names the collective before the rank of its laureates, as in "творчому
     * колективу – режисерці", so everything that stands before that dash belongs to the
     * collective rather than to the rank.
     *
     * Only a dash cuts the collective off: a hyphen stands inside the rank itself, as in
     * "кандидатові фізико-математичних наук", and has to survive.
     */
    private function normalizePrizeRank(string $text): string
    {
        $text = (string) preg_replace('/^.*['.self::PHRASE_DASH_CLASS.']\s*/u', '', Str::squish($text));

        return $this->cleanPrizeRank($text);
    }

    /**
     * Join the parts of the rank a decree splits with a comma.
     */
    private function joinRanks(string $left, string $right): string
    {
        return trim($left === '' ? $right : $left.', '.$right, ' ,');
    }

    /**
     * @return array{full_name: string, rank: string, is_posthumous: bool}
     */
    private function makePrizeAwardee(string $fullName, string $rank, bool $isPosthumous): array
    {
        // A decree names the pen name of a laureate behind the name, as in
        // "ДЖАМАЛАДІНОВІЙ Сусані Алімівні (Джамалі), артистці", and the pen name is not
        // a rank, so it is dropped along with the comma that follows it.
        $rank = (string) preg_replace('/^\([^)]*\),?\s*/u', '', trim($rank, self::PRIZE_RANK_TRIM));

        if (mb_strtolower(trim($rank, ' .;')) === 'посмертно') {
            $isPosthumous = true;
            $rank = '';
        }

        return [
            'full_name' => Str::convertCase(Str::squish($fullName), MB_CASE_TITLE),
            'rank' => trim($rank, self::PRIZE_RANK_TRIM),
            'is_posthumous' => $isPosthumous,
        ];
    }

    /**
     * Find the names that stand where a laureate name may stand.
     *
     * A decree writes a name either at the start of its entry, as in "ВАКАРЧУКА
     * Святослава Івановича – співака", or behind the label of its rank, as in "режисерці
     * ЖУРБІ Ользі Миколаївні". A name that follows a whole description closes that
     * description rather than naming a laureate, as in "… Інституту металофізики імені
     * Г.В.Курдюмова НАН України", де
     * великі літери є абревіатурою академії.
     *
     * @return list<array{full_name: string, offset: int}>
     */
    private function filterPrizeNames(string $segment): array
    {
        return array_values(array_filter(
            $this->matchPrizeNames($segment),
            fn (array $name): bool => $this->isPrizeNamePosition($segment, $name),
        ));
    }

    /**
     * Tell whether the name stands at the start of the segment or right behind the label
     * of the rank.
     *
     * @param  array{full_name: string, offset: int}  $name
     */
    private function isPrizeNamePosition(string $segment, array $name): bool
    {
        $label = $this->normalizePrizeRank(substr($segment, 0, $name['offset']));

        if ($label === '') {
            return true;
        }

        $words = preg_split('/\s+/u', $label, -1, PREG_SPLIT_NO_EMPTY);

        return count($words === false ? [] : $words) <= self::PRIZE_LABEL_WORDS;
    }

    /**
     * Find the names of the prize laureates the text mentions.
     *
     * @return list<array{full_name: string, offset: int}> the names with the byte offset each stands at
     */
    private function matchPrizeNames(string $text): array
    {
        if (preg_match_all(self::PRIZE_NAME_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        $names = [];

        $acronyms = ['НАН', 'НАНУ', 'НВО', 'ВАТ', 'ТОВ', 'ДП', 'КБ', 'НДІ', 'МВС', 'СБУ', 'ЗСУ', 'КНУ', 'ЛНУ', 'НТУ', 'УПЦ'];
        foreach ($matches[0] as $match) {
            $firstWord = explode(' ', $match[0], 2)[0];
            if (in_array(mb_strtoupper($firstWord), $acronyms, true)) {
                continue;
            }
            $names[] = ['full_name' => $match[0], 'offset' => $match[1]];
        }

        return $names;
    }

    private function normalizeAwardName(string $awardText): string
    {
        $awardName = Str::squish((string) preg_replace(self::AWARD_VERB_PATTERN, '', $awardText));

        $awardName = rtrim($awardName, ': ');

        if (preg_match(self::HERO_OF_UKRAINE_AWARD_PATTERN, $awardName) === 1) {
            return self::HERO_OF_UKRAINE_AWARD;
        }

        return $this->awardNameNormalizer->normalize($awardName);
    }

    /**
     * Read the targets of an amending decree out of the paragraphs of its body.
     *
     * The decree names the target in the paragraph that opens the next clause, as in
     * "в Указі Президента України від 14 серпня 2014 року № 651/2014 «Про
     * відзначення державними нагородами України»", and the entries that rewrite the
     * positions of that target follow it, so the entries are counted until the next
     * target opens.
     *
     * @return list<array{number: string, date: string, positions_count: int}>
     */
    private function parseAmendedDecrees(string $html, string $decreeUrl): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        if (! $this->isAmendmentDescription($this->buildDescriptionHaystack($document))) {
            return [];
        }

        $articleBody = $document->querySelector('div[itemprop="articleBody"]');

        if ($articleBody === null) {
            throw new DecreeParseException(__('Unable to parse the amended decrees [:url].', ['url' => $decreeUrl]));
        }

        /** @var array<string, array{number: string, date: string, positions_count: int}> $targets */
        $targets = [];
        $currentNumber = null;

        foreach ($this->readBlocks($articleBody) as $text) {
            $positions = preg_match_all(self::AMENDED_POSITION_PATTERN, $text);

            if (preg_match(self::AMENDED_DECREE_PATTERN, $text, $matches) === 1) {
                $currentNumber = $matches['number'];

                $targets[$currentNumber] ??= [
                    'number' => $currentNumber,
                    'date' => $this->resolveUkrainianDate($matches['date'], $decreeUrl)->toDateString(),
                    'positions_count' => 0,
                ];
            }

            if ($currentNumber !== null) {
                $targets[$currentNumber]['positions_count'] += $positions === false ? 0 : $positions;
            }
        }

        if ($targets === []) {
            throw new DecreeParseException(__('Unable to parse the amended decrees [:url].', ['url' => $decreeUrl]));
        }

        return array_values($targets);
    }

    /**
     * Tell whether the description of the decree names an amendment of other decrees.
     */
    private function isAmendmentDescription(string $haystack): bool
    {
        return preg_match(self::AMENDMENT_DESCRIPTION_PATTERN, $haystack) === 1;
    }
}
