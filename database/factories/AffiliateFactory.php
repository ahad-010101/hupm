<?php

namespace Database\Factories;

use App\Models\Affiliate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Affiliate>
 *
 * Approved at 50% by default, because most tests are about what an approved
 * affiliate can do. Status fields are not fillable, so they are set here
 * after creation rather than mass-assigned.
 */
class AffiliateFactory extends Factory
{
    protected $model = Affiliate::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'company' => fake()->company(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '(404) 555-0'.fake()->numberBetween(100, 199),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Affiliate $affiliate) {
            $affiliate->forceFill(array_merge([
                'status' => Affiliate::STATUS_APPROVED,
                'source' => Affiliate::SOURCE_ADMIN,
                'commission_amount' => '250.00',
                'referral_code' => Str::upper(Str::random(8)),
            ]));
        });
    }

    public function pending(): static
    {
        return $this->afterMaking(fn (Affiliate $a) => $a->forceFill([
            'status' => Affiliate::STATUS_PENDING,
            'source' => Affiliate::SOURCE_SELF,
            'commission_amount' => null,
            'referral_code' => null,
        ]));
    }

    public function suspended(): static
    {
        return $this->afterMaking(fn (Affiliate $a) => $a->forceFill(['status' => Affiliate::STATUS_SUSPENDED]));
    }

    /** What a referral pays this affiliate, as a decimal string ("300.00"); null for none. */
    public function commission(?string $amount): static
    {
        return $this->afterMaking(fn (Affiliate $a) => $a->forceFill(['commission_amount' => $amount]));
    }
}
