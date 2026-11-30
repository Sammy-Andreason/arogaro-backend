<?php

namespace App\Enums\Concerns;

use Illuminate\Support\Str;

/**
 * Labels an enum case from its name, e.g. SamdrupJongkhar becomes "Samdrup Jongkhar".
 */
trait HasHeadlineLabel
{
    public function getLabel(): string
    {
        return Str::headline($this->name);
    }
}
