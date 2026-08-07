<?php

namespace Database\Factories\Pages\Views;

use Illuminate\Database\Eloquent\Factories\Factory;
use Init\Photon\Profile\Views\ProfileView;

class ProfileViewFactory extends Factory
{
    protected $model = ProfileView::class;

    public function definition(): array
    {
        return [
            'id' => $this->faker->uuid(),
            'key' => $this->faker->slug(),
            'name' => $this->faker->words(3, true),
            'status' => 'active',
            'active_branch' => 'main',
            'main_branch_locked' => false,
            'source' => ['type' => 'preset', 'sourceId' => 'starter'],
            'meta' => ['region' => 'kz'],
            'latest_revision_id' => $this->faker->uuid(),
            'latest_branch_name' => 'main',
            'latest_tree' => [],
            'latest_tree_hash' => 'dummy',
            'latest_recorded_at' => now(),
        ];
    }
}
