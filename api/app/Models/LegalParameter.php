<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One of the six rates the law fixes in the templates' «Parámetros legales»
 * sheet (IVA general and reduced, IPS, CLEA, legal interest, AJD on the
 * loan). `value` is a fraction, as the engine takes it (0.21 = 21 %).
 *
 * One the package no longer has is retired (`retired_at`,
 * LegalParametersSeeder), never deleted: every query leaves it out, as the
 * engine would refuse it.
 */
class LegalParameter extends Model
{
    use SoftDeletes;

    public const DELETED_AT = 'retired_at';

    protected $fillable = ['value'];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'original_value' => 'float',
            'order' => 'integer',
        ];
    }
}
