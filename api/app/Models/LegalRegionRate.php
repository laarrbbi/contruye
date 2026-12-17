<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The ITP and AJD of an autonomous community, as the templates apply them to
 * a site in it (fractions: 0.1 = 10 %). `note` says what the general rate
 * leaves out (brackets, reduced rates, IGIC or IPSI).
 *
 * A community the package no longer has is retired (`retired_at`,
 * LegalParametersSeeder), never deleted: every query leaves it out, as the
 * engine would refuse it.
 */
class LegalRegionRate extends Model
{
    use SoftDeletes;

    public const DELETED_AT = 'retired_at';

    protected $fillable = ['itp', 'ajd'];

    protected function casts(): array
    {
        return [
            'itp' => 'float',
            'ajd' => 'float',
            'order' => 'integer',
        ];
    }
}
