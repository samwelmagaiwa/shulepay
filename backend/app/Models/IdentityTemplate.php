<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class IdentityTemplate extends Model
{
    use BelongsToSchool;

    public const ORIENTATIONS = ['landscape', 'portrait'];

    public const DESIGNS = ['executive', 'modern', 'classic', 'campus', 'prestige', 'horizon', 'academy', 'spectrum', 'emerald', 'sunset'];

    public const DEFAULT_COLORS = [
        'student' => '#1d4ed8', 'teaching' => '#047857', 'administrative' => '#6d28d9',
        'non_teaching' => '#b45309', 'security' => '#b91c1c',
    ];

    protected $fillable = ['school_id', 'name', 'orientation', 'design', 'options', 'is_default'];

    protected $casts = ['options' => 'array', 'is_default' => 'boolean'];

    public static function defaultOptions(): array
    {
        return [
            'colors' => self::DEFAULT_COLORS,
            // Second colour of the campus (top band), prestige (stripes), horizon (corner tab), academy (gold lines) and the three panel designs.
            'header_color' => '#ffcc00',
            'back_text' => 'This card is the property of the school and must be carried at all times. If found, please return it to the school office.',
            'signatory_title' => 'Head of School',
            'signatory_name' => '',
            'show_dob' => true,
            'show_blood_group' => true,
            'show_emergency' => true,
        ];
    }

    /** A school starts with these designs. */
    public static function ensureDefaults(): void
    {
        if (self::query()->exists()) {
            return;
        }
        $campus = self::defaultOptions();
        $campus['colors']['student'] = '#6666cc';
        $prestige = self::defaultOptions();
        $prestige['colors']['student'] = '#0b2f6b';
        $prestige['header_color'] = '#f2b705';
        $horizon = $prestige;
        $horizon['header_color'] = '#15943a';
        $academy = $prestige;
        $academy['colors']['student'] = '#14325c';
        $academy['header_color'] = '#d9a62e';

        $panel = fn (string $main, string $second) => array_replace_recursive(self::defaultOptions(), ['colors' => ['student' => $main], 'header_color' => $second]);

        foreach ([
            ['Executive landscape', 'landscape', 'executive', self::defaultOptions(), true],
            ['Executive portrait', 'portrait', 'executive', self::defaultOptions(), false],
            ['Campus', 'landscape', 'campus', $campus, false],
            ['Prestige', 'landscape', 'prestige', $prestige, false],
            ['Horizon', 'landscape', 'horizon', $horizon, false],
            ['Academy', 'landscape', 'academy', $academy, false],
            ['Spectrum', 'landscape', 'spectrum', $panel('#0f1b3d', '#ff5a36'), false],
            ['Emerald', 'landscape', 'emerald', $panel('#10284d', '#f2b51d'), false],
            ['Sunset', 'landscape', 'sunset', $panel('#121f3d', '#ff8a14'), false],
        ] as [$name, $orientation, $design, $options, $default]) {
            self::create(['name' => $name, 'orientation' => $orientation, 'design' => $design, 'options' => $options, 'is_default' => $default]);
        }
    }
}
