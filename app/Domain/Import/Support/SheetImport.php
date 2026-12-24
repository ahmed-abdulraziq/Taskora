<?php

namespace App\Domain\Import\Support;

use App\Domain\Companies\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adding many of something from an Excel file or a CSV. The file is read
 * and every row shown, with the reason one can't be added; then the good
 * rows are sent back, checked again and added together.
 */
abstract class SheetImport
{
    public const MAX_ROWS = 500;

    /** Lines above the column names, like a title. */
    private const HEADER_WITHIN = 10;

    /** What is imported: a key in lang/imports.php. */
    abstract public function key(): string;

    /**
     * The columns a file can have, the required one first.
     *
     * @return non-empty-list<string>
     */
    abstract public function columns(): array;

    /**
     * What each column may hold.
     *
     * @return array<string, mixed>
     */
    abstract protected function rules(): array;

    /**
     * Columns that hold one of a few words.
     *
     * @return list<string>
     */
    protected function options(): array
    {
        return [];
    }

    /**
     * Rows with their cells as the app keeps them, and what's wrong with
     * each beyond the rules.
     *
     * @param  list<array<string, string>>  $rows
     * @return list<array{values: array<string, string>, error: string|null}>
     */
    abstract protected function inspect(array $rows): array;

    /**
     * Adds rows that passed the check.
     *
     * @param  list<array<string, string>>  $rows
     */
    abstract protected function save(array $rows, User $actor): void;

    /**
     * Two example rows for the template.
     *
     * @return list<array<string, string>>
     */
    abstract protected function examples(): array;

    /**
     * @return array{columns: list<array{key: string, label: string}>, ignored: list<string>, rows: list<array{line: int, values: array<string, string>, error: string|null}>}
     */
    public function preview(UploadedFile $file): array
    {
        $lines = app(SheetReader::class)->read($file, self::MAX_ROWS + self::HEADER_WITHIN);
        [$header, $columns, $ignored] = $this->header($lines);
        $rows = [];
        $numbers = [];

        foreach ($lines as $number => $cells) {
            if ($number <= $header) {
                continue;
            }

            $values = array_map(fn (int $at) => $cells[$at] ?? '', $columns);

            if (implode('', $values) === '') {
                continue;
            }

            $rows[] = $values;
            $numbers[] = $number;
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('imports.errors.empty')]);
        }

        $labels = $this->labels();

        return [
            'columns' => array_map(fn (string $key) => ['key' => $key, 'label' => $labels[$key]], array_keys($columns)),
            'ignored' => $ignored,
            'rows' => array_map(fn (array $row, array $typed, int $line) => [
                'line' => $line,
                // "عالية" is shown as typed, not as the app's own word.
                'values' => [...$row['values'], ...array_intersect_key($typed, array_flip($this->options()))],
                'error' => $row['error'],
            ], $this->check($rows), $rows, $numbers),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{added: int, skipped: int}
     */
    public function run(array $rows, User $actor): array
    {
        return DB::transaction(function () use ($rows, $actor) {
            $checked = $this->check($rows);
            $good = array_column(array_filter($checked, fn (array $row) => $row['error'] === null), 'values');

            if ($good !== []) {
                $this->save($good, $actor);
                AuditLog::record($actor, 'import.'.$this->key(), null, ['count' => count($good)]);
            }

            return ['added' => count($good), 'skipped' => count($checked) - count($good)];
        });
    }

    /**
     * An Excel file with the column names and two examples.
     */
    public function template(): string
    {
        $row = fn (array $values) => array_map(fn (string $column) => (string) ($values[$column] ?? ''), $this->columns());

        return app(SheetWriter::class)->write(
            [$row($this->labels()), ...array_map($row, $this->examples())],
            app()->getLocale() === 'ar',
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{values: array<string, string>, error: string|null}>
     */
    private function check(array $rows): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('imports.errors.too_many', ['max' => self::MAX_ROWS])]);
        }

        $columns = array_flip($this->columns());
        $clean = array_map(fn (array $row) => array_map(
            fn (mixed $value) => is_scalar($value) ? trim((string) $value) : '',
            array_intersect_key($row, $columns),
        ), $rows);
        $labels = $this->labels();
        $rules = $this->rules();

        return array_map(function (array $row) use ($rules, $labels) {
            $values = array_map(fn (string $value) => $value === '' ? null : $value, $row['values']);
            $validator = Validator::make($values, $rules, [], $labels);

            return ['values' => $row['values'], 'error' => $validator->fails() ? $validator->errors()->first() : $row['error']];
        }, $this->inspect($clean));
    }

    /**
     * The line that names the columns, where each one is, and the names
     * that mean nothing here.
     *
     * @param  array<int, list<string>>  $lines
     * @return array{int, array<string, int>, list<string>}
     */
    private function header(array $lines): array
    {
        $names = $this->names();

        foreach (array_slice($lines, 0, self::HEADER_WITHIN, true) as $number => $cells) {
            $columns = [];
            $ignored = [];

            foreach ($cells as $at => $cell) {
                $column = $names[CellText::key($cell)] ?? null;

                if ($column !== null && ! isset($columns[$column])) {
                    $columns[$column] = $at;
                } elseif ($cell !== '') {
                    $ignored[] = mb_substr($cell, 0, 60);
                }
            }

            if (isset($columns[$this->columns()[0]])) {
                return [$number, $columns, $ignored];
            }
        }

        throw ValidationException::withMessages(['file' => __('imports.errors.no_header', ['column' => $this->labels()[$this->columns()[0]]])]);
    }

    /**
     * Every name a column goes by, in both languages.
     *
     * @return array<string, string>
     */
    private function names(): array
    {
        $names = [];

        foreach ($this->columns() as $column) {
            $names[CellText::key($column)] = $column;

            foreach (['en', 'ar'] as $locale) {
                $names[CellText::key($this->labels($locale)[$column])] = $column;

                foreach ((array) trans('imports.'.$this->key().'.also.'.$column, [], $locale) as $name) {
                    $names[CellText::key((string) $name)] ??= $column;
                }
            }
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    private function labels(?string $locale = null): array
    {
        $labels = [];

        foreach ($this->columns() as $column) {
            $labels[$column] = (string) trans('imports.'.$this->key().'.columns.'.$column, [], $locale);
        }

        return $labels;
    }

    protected function error(string $key): string
    {
        return (string) __('imports.'.$this->key().'.errors.'.$key);
    }

    /**
     * The case a word means: its value, or any of its names.
     *
     * @param  array<string, list<string>>  $options  value => names
     */
    protected function pick(string $text, array $options): ?string
    {
        $word = CellText::key($text);

        foreach ($options as $value => $names) {
            if (in_array($word, array_map(CellText::key(...), [(string) $value, ...$names]), true)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * Names from a list in lang/imports.php, in both languages.
     *
     * @param  list<string>  $values
     * @return array<string, list<string>>
     */
    protected function words(string $list, array $values): array
    {
        $words = [];

        foreach ($values as $value) {
            $words[$value] = array_values(array_map(strval(...), array_merge(
                (array) trans("imports.{$this->key()}.{$list}.{$value}", [], 'en'),
                (array) trans("imports.{$this->key()}.{$list}.{$value}", [], 'ar'),
            )));
        }

        return $words;
    }
}
