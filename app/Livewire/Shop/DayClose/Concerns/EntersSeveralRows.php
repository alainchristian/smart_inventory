<?php

namespace App\Livewire\Shop\DayClose\Concerns;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Several entries in one form, saved together. Rows are keyed by a stable
 * string ('r…'), not by position, so removing one never re-binds the inputs
 * of the others.
 */
trait EntersSeveralRows
{
    public const MAX_ROWS = 30;

    public array $rows = [];

    /** The fields of an empty row. */
    abstract protected function blankRow(): array;

    /** Has the user put anything in this row? */
    abstract protected function rowIsFilled(array $row): bool;

    /** Does this row have everything needed to be saved? */
    abstract protected function rowIsComplete(array $row): bool;

    /** Another line may only be added once every line is filled in. */
    public function canAddRow(): bool
    {
        if (count($this->rows) >= self::MAX_ROWS) {
            return false;
        }

        foreach ($this->rows as $row) {
            if (! $this->rowIsComplete(array_merge($this->blankRow(), (array) $row))) {
                return false;
            }
        }

        return true;
    }

    /** Lines the user has put something in, i.e. what a save would record. */
    public function filledCount(): int
    {
        return count(array_filter($this->rows, fn ($row) => $this->rowIsFilled(array_merge($this->blankRow(), (array) $row))));
    }

    public function addRow(): void
    {
        if (! $this->canAddRow()) {
            return;
        }

        $this->appendRow();
        $this->dispatch('row-added');
    }

    private function appendRow(): void
    {
        $this->rows['r' . Str::lower(Str::random(8))] = $this->blankRow();
    }

    public function removeRow(string $key): void
    {
        unset($this->rows[$key]);
        $this->resetErrorBag();

        if ($this->rows === []) {
            $this->appendRow();
        }
    }

    protected function resetRows(): void
    {
        $this->rows = [];
        $this->appendRow();
    }

    /**
     * Validate every row at once. Rows left untouched are dropped, unless they
     * are all there is (then the user needs to see what's missing).
     */
    protected function validateRows(array $rules, array $messages = []): void
    {
        // $rows comes from the browser: keep only known fields, as text
        $blank = $this->blankRow();
        $this->rows = array_map(
            fn ($row) => array_map(
                fn ($value) => is_scalar($value) ? (string) $value : '',
                array_merge($blank, array_intersect_key((array) $row, $blank))
            ),
            array_slice($this->rows, 0, self::MAX_ROWS, true)
        );

        $filled = array_filter($this->rows, fn ($row) => $this->rowIsFilled($row));
        if ($filled !== []) {
            $this->rows = $filled;
        } elseif ($this->rows === []) {
            $this->appendRow();
        }

        $prefixed = [];
        foreach ($rules as $field => $rule) {
            $prefixed["rows.*.$field"] = $rule;
        }
        $prefixedMessages = [];
        foreach ($messages as $key => $message) {
            $prefixedMessages["rows.*.$key"] = $message;
        }

        try {
            $this->validate($prefixed, $prefixedMessages);
        } catch (ValidationException $e) {
            $this->dispatch('rows-invalid');
            throw $e;
        }
    }

    /**
     * The balance has to cover all rows together, not each on its own. Marks
     * the first row that takes the channel below zero.
     */
    protected function overdraws(string $field, int $available, string $label, ?callable $only = null): bool
    {
        $spent = 0;
        foreach ($this->rows as $key => $row) {
            if ($only && ! $only($row)) {
                continue;
            }
            $amount = (int) ($row[$field] ?? 0);
            $spent += $amount;
            if ($amount > 0 && $spent > $available) {
                $this->addError("rows.$key.$field", "Not enough $label: " . number_format(max(0, $available)) . ' RWF available for all entries together.');
                $this->dispatch('rows-invalid');

                return true;
            }
        }

        return false;
    }

    /**
     * A hidden column that failed validation is opened so it can be fixed.
     *
     * @param array<string, string> $columns row field => the property showing it
     */
    protected function revealColumns(\Illuminate\Validation\ValidationException $e, array $columns): void
    {
        foreach (array_keys($e->errors()) as $key) {
            $property = $columns[\Illuminate\Support\Str::afterLast($key, '.')] ?? null;
            if ($property !== null) {
                $this->{$property} = true;
            }
        }
    }
}
