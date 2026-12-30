<?php

use App\Domain\Formats\ConferenceGenerator;
use App\Domain\Formats\DoubleEliminationGenerator;
use App\Domain\Formats\FixtureGenerator;
use App\Domain\Formats\FormatRegistry;
use App\Domain\Formats\GroupStageGenerator;
use App\Domain\Formats\RoundRobinDoubleGenerator;
use App\Domain\Formats\RoundRobinSingleGenerator;
use App\Domain\Formats\SingleEliminationGenerator;
use App\Enums\StageFormat;

describe('FormatRegistry', function () {
    it('resolves a RoundRobinSingleGenerator for RoundRobinSingle', function () {
        $registry = app(FormatRegistry::class);

        expect($registry->for(StageFormat::RoundRobinSingle))
            ->toBeInstanceOf(RoundRobinSingleGenerator::class);
    });

    it('resolves a RoundRobinDoubleGenerator for RoundRobinDouble', function () {
        $registry = app(FormatRegistry::class);

        expect($registry->for(StageFormat::RoundRobinDouble))
            ->toBeInstanceOf(RoundRobinDoubleGenerator::class);
    });

    it('resolves a GroupStageGenerator for GroupStage', function () {
        $registry = app(FormatRegistry::class);

        expect($registry->for(StageFormat::GroupStage))
            ->toBeInstanceOf(GroupStageGenerator::class);
    });

    it('resolves a SingleEliminationGenerator for SingleElimination', function () {
        $registry = app(FormatRegistry::class);

        expect($registry->for(StageFormat::SingleElimination))
            ->toBeInstanceOf(SingleEliminationGenerator::class);
    });

    it('resolves a ConferenceGenerator for Conference', function () {
        $registry = app(FormatRegistry::class);

        expect($registry->for(StageFormat::Conference))
            ->toBeInstanceOf(ConferenceGenerator::class);
    });

    it('resolves a DoubleEliminationGenerator for DoubleElimination', function () {
        $registry = app(FormatRegistry::class);

        expect($registry->for(StageFormat::DoubleElimination))
            ->toBeInstanceOf(DoubleEliminationGenerator::class);
    });

    it('resolves a generator for every declared format', function (StageFormat $format) {
        $registry = app(FormatRegistry::class);

        expect($registry->supports($format))->toBeTrue();
        expect($registry->for($format))->toBeInstanceOf(FixtureGenerator::class);
    })->with(StageFormat::cases());
});
