<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Module;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Module>
 */
class ModuleFactory extends Factory
{
    /** @var array<int, int> the last place given in each course: a batch (`count(3)`) is made before it is saved */
    private static array $placed = [];

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            // The next place in its course: a position is unique there.
            'order' => function (array $attributes) {
                $course = (int) $attributes['course_id'];

                return self::$placed[$course] = max((int) Module::query()->where('course_id', $course)->max('order'), self::$placed[$course] ?? 0) + 1;
            },
            'title_es' => 'Fase — '.fake()->sentence(3),
            'title_en' => null,
        ];
    }
}
