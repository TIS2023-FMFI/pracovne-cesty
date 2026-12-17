<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use Hash;
use Illuminate\Database\Eloquent\Factories\Factory;

class UserFactory extends Factory
{
    /**
     * Personal numbers above this one are placeholders the application hands out to people
     * without a real one; user synchronisation with Pritomnost skips them.
     */
    private const HIGHEST_REAL_PERSONAL_ID = 10790001;

    /** Length of users.academic_degrees. */
    private const ACADEMIC_DEGREES_MAX_LENGTH = 30;

    protected $model = User::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $skFake = fake('sk_SK');

        $gender = fake()->randomElement(['female', 'male']);

        $titles = $this->academicDegrees();

        return [
            'first_name' => $skFake->firstName($gender),
            'last_name' => $skFake->lastName($gender),
            'academic_degrees' => $titles,
            'personal_id' => (string) fake()->unique()->numberBetween(1000, self::HIGHEST_REAL_PERSONAL_ID),
            'department' => fake()->randomElement(['KAI', 'KDMFI', 'KI', 'KAMŠ', 'KAG', 'KMANM']),
            'email' => fake()->unique()->safeEmail(),
            'address' => $skFake->address(),

            'user_type' => fake()->randomElement(UserType::cases()),
            'username' => fake()->unique()->userName(),
            'password' => Hash::make('password'),

            'status' => fake()->randomElement(UserStatus::cases()),
            'last_login' => fake()->dateTimeThisDecade(),

            'iban' => fake()->iban('SK'),
            'spp_user_type' => fake()->numberBetween(1, 10),
        ];
    }

    /**
     * Up to two random degrees; more would not fit the column.
     */
    private function academicDegrees(): string
    {
        $degrees = '';
        for ($i = 0; $i < 2; $i++) {
            $degree = fake('sk_SK')->optional()->title();
            $candidate = $degrees === '' ? (string) $degree : $degrees.', '.$degree;

            if ($degree !== null && mb_strlen($candidate) <= self::ACADEMIC_DEGREES_MAX_LENGTH) {
                $degrees = $candidate;
            }
        }

        return $degrees;
    }

    public function employee(): static
    {
        return $this->activeOfType(UserType::EMPLOYEE);
    }

    public function phdStudent(): static
    {
        return $this->activeOfType(UserType::PHD_STUDENT);
    }

    public function student(): static
    {
        return $this->activeOfType(UserType::STUDENT);
    }

    public function extern(): static
    {
        return $this->activeOfType(UserType::EXTERN);
    }

    public function secretariat(): static
    {
        return $this->employee()->withRole(Role::SECRETARIAT);
    }

    public function management(): static
    {
        return $this->employee()->withRole(Role::MANAGEMENT);
    }

    /** The technical administrator. */
    public function admin(): static
    {
        return $this->employee()->withRole(Role::ADMIN);
    }

    public function withRole(Role $role): static
    {
        return $this->afterCreating(static fn (User $user) => $user->assignRole($role));
    }

    public function inactive(): static
    {
        return $this->state(['status' => UserStatus::INACTIVE]);
    }

    private function activeOfType(UserType $type): static
    {
        return $this->state(['user_type' => $type, 'status' => UserStatus::ACTIVE]);
    }
}
