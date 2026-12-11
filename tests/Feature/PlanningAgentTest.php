<?php

use Illuminate\Support\Facades\Artisan;
use Tackle\Agents\PlanningAgent;

it('PlanningAgent only exposes read-only tools', function () {
    $agent = app(PlanningAgent::class);
    // The tools are wrapped in the safety layer, so they are identified by
    // the name they dispatch under rather than by their class.
    $tools = collect($agent->tools())->map(fn ($t) => $t->name());

    expect($tools)->toContain('ReadFile')
        ->toContain('SearchCode')
        ->not->toContain('EditFile')
        ->not->toContain('WriteFile')
        ->not->toContain('RunShell');
});

it('PlanningAgent instructions demand a plan, not edits', function () {
    $instructions = app(PlanningAgent::class)->instructions();

    expect($instructions)->toContain('PLAN')
        ->and($instructions)->toContain('read-only');
});

it('ai:code exposes the --plan option', function () {
    $definition = Artisan::all()['ai:code']->getDefinition();

    expect($definition->hasOption('plan'))->toBeTrue();
});
