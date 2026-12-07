<?php

namespace Opencast\Models\REST;

/**
 * Legacy Opencast transport for a scene selection.
 *
 * Keep workflow names, prefixes and property serialization here so this mapping
 * can later move to opencast-php-library or use capture-agent settings instead.
 * See opencast/opencast#6992 and #8213; no CA API 2.0 behavior is implemented.
 */
class RoomSceneMapping
{
    public static function map($scene, $parameter)
    {
        if ($scene === null) {
            return ['workflow_properties' => '', 'agent_parameters' => ''];
        }
        // Also validate saved snapshots before serializing Java properties.
        if (!is_string($scene) || !preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $scene)
            || !is_string($parameter) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,127}$/D', $parameter)) {
            throw new \InvalidArgumentException('Ungültige Raumszenenparameter.');
        }
        $property = $parameter . '=' . $scene . "\n";
        return [
            'workflow_properties' => $property,
            'agent_parameters' => 'org.opencastproject.workflow.config.' . $property,
        ];
    }
}
