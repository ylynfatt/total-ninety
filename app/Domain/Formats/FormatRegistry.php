<?php

namespace App\Domain\Formats;

use App\Enums\StageFormat;
use DomainException;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves the correct FixtureGenerator implementation for a given
 * StageFormat. Backed by the service container so generators with
 * dependencies (like RoundRobinDoubleGenerator depending on
 * RoundRobinSingleGenerator) are autowired.
 *
 * Every StageFormat has a generator registered here. supports() and
 * supportedFormats() read straight off that map, so the stage form only
 * ever offers formats that can actually produce fixtures, and for() throws
 * DomainException on an unregistered format rather than silently producing
 * zero fixtures.
 */
class FormatRegistry
{
    /**
     * @var array<string, class-string<FixtureGenerator>>
     */
    private array $generators = [
        // Populated below in the constructor.
    ];

    public function __construct(private readonly Container $container)
    {
        $this->generators = [
            StageFormat::RoundRobinSingle->value => RoundRobinSingleGenerator::class,
            StageFormat::RoundRobinDouble->value => RoundRobinDoubleGenerator::class,
            StageFormat::GroupStage->value => GroupStageGenerator::class,
            StageFormat::SingleElimination->value => SingleEliminationGenerator::class,
            StageFormat::DoubleElimination->value => DoubleEliminationGenerator::class,
            StageFormat::Conference->value => ConferenceGenerator::class,
        ];
    }

    /** @return list<StageFormat> */
    public function supportedFormats(): array
    {
        return array_values(array_filter(StageFormat::cases(), $this->supports(...)));
    }

    public function for(StageFormat $format): FixtureGenerator
    {
        if (! isset($this->generators[$format->value])) {
            throw new DomainException(
                "No fixture generator is registered for stage format [{$format->value}]."
            );
        }

        return $this->container->make($this->generators[$format->value]);
    }

    /**
     * Whether a generator is registered for the given format.
     */
    public function supports(StageFormat $format): bool
    {
        return isset($this->generators[$format->value]);
    }
}
