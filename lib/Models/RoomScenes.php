<?php

namespace Opencast\Models;

/** Scene configuration belongs to the capture agent assigned to a room. */
class RoomScenes
{
    public static function validate($config)
    {
        if (!is_array($config) || !isset($config['scenes']) || !is_array($config['scenes'])) {
            throw new \InvalidArgumentException('Ungültige Raumszenenkonfiguration.');
        }
        $parameter = $config['parameter'] ?? 'room_scene';
        if (!is_string($parameter) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,127}$/D', $parameter)
            || in_array($parameter, ['mediaPackage', 'capture.device.names'])) {
            throw new \InvalidArgumentException('Ungültiger Workflow-Parameter.');
        }
        $ids = [];
        $scenes = [];
        foreach ($config['scenes'] as $scene) {
            $id = $scene['id'] ?? null;
            $title = $scene['title'] ?? null;
            $image = $scene['image'] ?? '';
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $id)
                || in_array($id, $ids, true) || !is_string($title) || trim($title) === ''
                || !is_string($image)) {
                throw new \InvalidArgumentException('Ungültige Raumszene: Kennung oder Titel prüfen.');
            }
            if ($image !== '') {
                RoomSceneImage::decode($image);
            }
            $ids[] = $id;
            $scenes[] = ['id' => $id, 'title' => trim($title), 'image' => $image];
        }
        $default = $config['default'] ?? '';
        if ($scenes && !in_array($default, $ids, true)) {
            throw new \InvalidArgumentException('Bitte eine Standard-Szene wählen.');
        }
        $result = ['parameter' => $parameter, 'default' => $scenes ? $default : '', 'scenes' => $scenes];
        if (strlen(json_encode($result)) > RoomSceneImage::MAX_CONFIG_BYTES) {
            throw new \InvalidArgumentException('Die Raumszenen dürfen insgesamt höchstens 8 MiB belegen.');
        }
        return $result;
    }

    public static function forResource($resource)
    {
        return json_decode($resource['room_scenes'] ?? '', true)
            ?: ['parameter' => 'room_scene', 'default' => '', 'scenes' => []];
    }

    public static function resolve($config, $selection = null)
    {
        if ($selection === null || $selection === '') {
            return $config['default'] === '' ? null : $config['default'];
        }
        if (!is_string($selection) || !in_array($selection, array_column($config['scenes'], 'id'), true)) {
            throw new \InvalidArgumentException('Die gewählte Raumszene ist nicht verfügbar.');
        }
        return $selection;
    }

    /** Scheduling lists carry preview flags; the image itself is loaded separately. */
    public static function forScheduling($config)
    {
        foreach ($config['scenes'] as &$scene) {
            $scene['image'] = !empty($scene['image']);
        }
        unset($scene);
        return $config;
    }
}
