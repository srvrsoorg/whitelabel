<?php

namespace Database\Factories;

use App\Models\Server\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Server> a connected server of v8 */
class ServerFactory extends Factory
{
    protected $model = Server::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->domainWord().fake()->numberBetween(1, 9999),
            'ip' => fake()->unique()->ipv4(),
            'web_server' => 'nginx',
            'database_type' => '',
            'version' => '24.04',
            'agent_status' => '1',
            'sa_server_id' => fake()->unique()->numberBetween(1000, 999999),
            'sa_id_updated' => true,
        ];
    }

    /** Made with the old ServerAvatar: its number means nothing now. */
    public function old(int $id = 105): static
    {
        return $this->state(['sa_server_id' => $id, 'sa_id_updated' => false]);
    }

    public function creating(): static
    {
        return $this->state(['agent_status' => 'installing']);
    }
}
