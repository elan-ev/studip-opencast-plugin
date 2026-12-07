<?php

namespace Opencast\Routes\RoomScenes;

use Opencast\Errors\Error;
use Opencast\Models\Resources;
use Opencast\Models\RoomScenes;
use Opencast\Models\RoomSceneImage;
use Opencast\OpencastController;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Room previews are available to authenticated Stud.IP users. */
class SceneImage extends OpencastController
{
    public function __invoke(Request $request, Response $response, $args)
    {
        $resource = Resources::findByResource_id($args['resource_id']);
        if (!$resource) {
            throw new Error('Vorschaubild nicht gefunden.', 404);
        }
        foreach (RoomScenes::forResource($resource)['scenes'] as $scene) {
            if ($scene['id'] !== $args['scene_id'] || empty($scene['image'])) {
                continue;
            }
            try {
                $image = RoomSceneImage::decode($scene['image']);
            } catch (\InvalidArgumentException $exception) {
                throw new Error('Vorschaubild nicht gefunden.', 404);
            }
            $response->getBody()->write($image['data']);
            return $response->withHeader('Content-Type', $image['mime'])
                ->withHeader('Content-Length', (string) strlen($image['data']))
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Cache-Control', 'private, no-cache');
        }
        throw new Error('Vorschaubild nicht gefunden.', 404);
    }
}
