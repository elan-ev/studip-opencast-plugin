<?php
/** Standalone regression checks: php tests/unit/room_scenes.php */
require __DIR__ . '/../../lib/Models/RoomScenes.php';
require __DIR__ . '/../../lib/Models/RoomSceneImage.php';

use Opencast\Models\RoomScenes;

function check($actual, $expected)
{
    if ($actual !== $expected) {
        throw new RuntimeException(var_export([$actual, $expected], true));
    }
}

function rejects($callback)
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return;
    }
    throw new RuntimeException('Invalid scene configuration was accepted');
}

$empty = RoomScenes::forResource(null);
check(RoomScenes::resolve($empty), null);

$image = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';
$config = RoomScenes::validate([
    'parameter' => 'ptz.scene',
    'default' => 'desk',
    'scenes' => [
        ['id' => 'desk', 'title' => 'Rednerpult'],
        ['id' => 'board', 'title' => 'Tafel', 'image' => $image],
    ],
]);
check(RoomScenes::resolve($config), 'desk');
check(RoomScenes::resolve($config, ''), 'desk');
check(RoomScenes::resolve($config, 'board'), 'board');

check(RoomScenes::forResource(['room_scenes' => json_encode($config)]), $config);
$single = $config;
$single['scenes'] = [$single['scenes'][0]];
check(RoomScenes::resolve(RoomScenes::validate($single)), 'desk');
$zero = $single;
$zero['default'] = '0';
$zero['scenes'][0]['id'] = '0';
check(RoomScenes::resolve(RoomScenes::validate($zero)), '0');
rejects(fn() => RoomScenes::resolve($config, 'other-device'));
rejects(fn() => RoomScenes::resolve($config, ['board']));
rejects(fn() => RoomScenes::validate(array_replace($config, ['default' => 'missing'])));
rejects(fn() => RoomScenes::validate(array_replace($config, ['parameter' => "scene\ninjected"])));
rejects(fn() => RoomScenes::validate(array_replace($config, ['scenes' => [$config['scenes'][0], $config['scenes'][0]]])));
foreach (['javascript:alert(1)', 'data:image/svg+xml,test', 'file:///tmp/image', 'https://example.org/board.jpg'] as $invalidImage) {
    $invalid = $config;
    $invalid['scenes'][0]['image'] = $invalidImage;
    rejects(fn() => RoomScenes::validate($invalid));
}
$invalid = $config;
$invalid['scenes'][0]['id'] = "desk\nother=true";
rejects(fn() => RoomScenes::validate($invalid));
$invalid = $config;
$invalid['scenes'][0]['title'] = ' ';
rejects(fn() => RoomScenes::validate($invalid));
$stored = RoomScenes::forResource(['room_scenes' => json_encode($config)]);
check($stored['scenes'][1]['image'], $image);
$list = RoomScenes::forScheduling($stored);
check($list['scenes'][0]['image'], false);
check($list['scenes'][1]['image'], true);
check(strpos(json_encode($list), 'base64'), false);
// Deleting a preview persists an empty field and removes it from scheduling lists.
$stored['scenes'][1]['image'] = '';
$deleted = RoomScenes::forResource(['room_scenes' => json_encode(RoomScenes::validate($stored))]);
check(RoomScenes::forScheduling($deleted)['scenes'][1]['image'], false);
echo "Room scene regression checks passed.\n";
