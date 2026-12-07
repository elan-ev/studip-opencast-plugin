<?php
/** Standalone regression checks: php tests/unit/room_scene_images.php */
namespace Opencast\Models {
    // Isolate HTTP/image behavior from the Stud.IP database connection.
    class Resources
    {
        public static $resource;

        public static function findByResource_id($id)
        {
            return $id === 'room' ? self::$resource : null;
        }
    }
}

namespace {
    require __DIR__ . '/../../vendor-studip6/autoload.php';
    require __DIR__ . '/../../lib/OpencastController.php';
    require __DIR__ . '/../../lib/Errors/Error.php';
    require __DIR__ . '/../../lib/Models/RoomScenes.php';
    require __DIR__ . '/../../lib/Models/RoomSceneImage.php';
    require __DIR__ . '/../../lib/Routes/RoomScenes/SceneImage.php';

    use Opencast\Models\RoomSceneImage;
    use Opencast\Models\Resources;
    use Opencast\Routes\RoomScenes\SceneImage;
    use GuzzleHttp\Psr7\ServerRequest;
    use GuzzleHttp\Psr7\Response;

    function rejectsImage($data)
    {
        try {
            RoomSceneImage::decode($data);
        } catch (InvalidArgumentException $exception) {
            return;
        }
        throw new RuntimeException('Invalid image was accepted');
    }

    $base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC';
    $image = 'data:image/png;base64,' . $base64;
    $decoded = RoomSceneImage::decode($image);
    if ($decoded !== ['mime' => 'image/png', 'data' => base64_decode($base64)]) {
        throw new RuntimeException('Uploaded image was not decoded correctly');
    }
    rejectsImage('data:image/jpeg;base64,' . $base64); // MIME does not match bytes.
    rejectsImage('data:image/png;base64,broken');
    rejectsImage('data:image/svg+xml;base64,' . base64_encode('<svg/>'));
    rejectsImage('data:image/png;base64,' . str_repeat('A', 4 * ceil(RoomSceneImage::MAX_BYTES / 3) + 4));
    // Oversized dimensions with otherwise recognisable PNG headers.
    $oversized = substr_replace($decoded['data'], pack('N', 4097), 16, 4);
    rejectsImage('data:image/png;base64,' . base64_encode($oversized));

    Resources::$resource = ['room_scenes' => json_encode([
        'scenes' => [['id' => 'board', 'image' => $image]],
    ])];
    $handler = (new ReflectionClass(SceneImage::class))->newInstanceWithoutConstructor();
    $request = new ServerRequest('GET', '/room-scenes/room/board/image');
    $response = $handler($request, new Response(), ['resource_id' => 'room', 'scene_id' => 'board']);
    if ((string) $response->getBody() !== $decoded['data']
        || $response->getHeaderLine('Content-Type') !== 'image/png'
        || $response->getHeaderLine('X-Content-Type-Options') !== 'nosniff'
        || $response->getHeaderLine('Cache-Control') !== 'private, no-cache') {
        throw new RuntimeException('Image endpoint returned the wrong content or headers');
    }
    foreach ([
        ['resource_id' => 'unknown', 'scene_id' => 'board'],
        ['resource_id' => 'room', 'scene_id' => 'unknown'],
    ] as $args) {
        try {
            $handler($request, new Response(), $args);
            throw new RuntimeException('Missing image did not return 404');
        } catch (\Opencast\Errors\Error $error) {
            if ($error->getCode() !== 404) {
                throw $error;
            }
        }
    }
    // After deleting the preview the endpoint must stop serving it.
    Resources::$resource = ['room_scenes' => '{"scenes":[{"id":"board","image":""}]}'];
    try {
        $handler($request, new Response(), ['resource_id' => 'room', 'scene_id' => 'board']);
        throw new RuntimeException('Deleted image was still available');
    } catch (\Opencast\Errors\Error $error) {
        if ($error->getCode() !== 404) {
            throw $error;
        }
    }
    echo "Room scene image regression checks passed.\n";
}
