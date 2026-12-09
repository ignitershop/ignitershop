<?php

declare(strict_types=1);

if (! function_exists('field_aria')) {
    /**
     * The accessibility attributes of a form control, with a leading space:
     * `aria-describedby` naming its hint (`{id}-hint`) and error
     * (`{id}-error`) when they are shown, and `aria-invalid="true"` with an
     * error. Give the hint and the error element those ids. Empty when the
     * control has neither.
     *
     *     <input id="field-name" …<?= field_aria('field-name', $hint !== null, $error !== null); ?>>
     *     <small class="form-hint" id="field-name-hint">…</small>
     *     <div class="invalid-feedback d-block" id="field-name-error">…</div>
     */
    function field_aria(string $id, bool $hint = false, bool $error = false): string
    {
        $describedBy = [];

        if ($hint) {
            $describedBy[] = $id . '-hint';
        }

        if ($error) {
            $describedBy[] = $id . '-error';
        }

        $ids        = array_map(static fn (string $describedId): string => esc($describedId, 'attr'), $describedBy);
        $attributes = $ids === [] ? '' : ' aria-describedby="' . implode(' ', $ids) . '"';

        return $attributes . ($error ? ' aria-invalid="true"' : '');
    }
}
