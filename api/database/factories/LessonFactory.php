<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\Module;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    /** @var array<int, int> the last place given in each module: a batch (`count(3)`) is made before it is saved */
    private static array $placed = [];

    public function definition(): array
    {
        return [
            'module_id' => Module::factory(),
            // The next place in its module: a position is unique there.
            'order' => function (array $attributes) {
                $module = (int) $attributes['module_id'];

                return self::$placed[$module] = max((int) Lesson::query()->where('module_id', $module)->max('order'), self::$placed[$module] ?? 0) + 1;
            },
            'title_es' => 'Lección — '.fake()->sentence(4),
            'title_en' => null,
            'bunny_video_id' => fake()->uuid(),
            'duration_seconds' => fake()->numberBetween(600, 2400),
            'is_free_preview' => false,
            'attachments' => null,
        ];
    }

    public function freePreview(): static
    {
        return $this->state(fn () => ['is_free_preview' => true]);
    }
}
