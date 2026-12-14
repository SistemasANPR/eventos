<?php

declare(strict_types=1);

use App\Support\Landings\LandingNodes;

it('CA-038-1: a v1 landing reads as a node tree without changing the saved data', function (): void {
    $v1 = [
        ['id' => 'a', 'type' => 'hero', 'title' => ['es' => 'Hola']],
        ['id' => 'b', 'type' => 'columns', 'ratio' => '50-50', 'columns' => [
            ['blocks' => [['id' => 'c', 'type' => 'rich_text', 'html' => ['es' => '<p>x</p>']]]],
            // Forma anterior de una columna: texto simple.
            ['kind' => 'text', 'html' => ['es' => '<p>y</p>']],
        ]],
        ['id' => 'd', 'type' => 'faq'],
    ];
    $before = $v1;

    $nodes = LandingNodes::fromBlocks($v1);

    expect($v1)->toBe($before)
        ->and($nodes)->toHaveCount(3)
        ->and($nodes[0])->toMatchArray(['id' => 'a', 'type' => 'hero', 'children' => []])
        ->and($nodes[0]['settings']['title'])->toBe(['es' => 'Hola'])
        ->and($nodes[1]['type'])->toBe('container')
        ->and($nodes[1]['settings']['ratio'])->toBe('50-50')
        ->and($nodes[1]['children'])->toHaveCount(2)
        ->and($nodes[1]['children'][0]['type'])->toBe('column')
        ->and($nodes[1]['children'][0]['children'][0]['id'])->toBe('c')
        ->and($nodes[1]['children'][1]['children'][0]['type'])->toBe('rich_text')
        ->and(LandingNodes::count($nodes))->toBe(7)
        ->and(LandingNodes::depth($nodes))->toBe(3);
});

it('CA-038-1: an empty or unknown v1 list reads as an empty tree', function (): void {
    expect(LandingNodes::fromBlocks([]))->toBe([])
        ->and(LandingNodes::count([]))->toBe(0)
        ->and(LandingNodes::depth([]))->toBe(0)
        ->and(LandingNodes::SCHEMA_VERSION)->toBe(2)
        ->and(LandingNodes::MAX_NODES)->toBe(200)
        ->and(LandingNodes::MAX_DEPTH)->toBe(4)
        ->and(LandingNodes::MAX_BYTES)->toBe(512 * 1024);
});
