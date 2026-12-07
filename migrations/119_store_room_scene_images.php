<?php

class StoreRoomSceneImages extends Migration
{
    public function description()
    {
        return 'Allow uploaded room scene previews in database configuration';
    }

    public function up()
    {
        DBManager::get()->exec('ALTER TABLE oc_resources MODIFY room_scenes MEDIUMTEXT NULL');
        SimpleORMap::expireTableScheme();
    }

    public function down()
    {
        // Remove uploaded previews before narrowing the column to TEXT.
        $db = DBManager::get();
        $rows = $db->query('SELECT resource_id, room_scenes FROM oc_resources WHERE room_scenes IS NOT NULL');
        $update = $db->prepare('UPDATE oc_resources SET room_scenes = ? WHERE resource_id = ?');
        foreach ($rows as $row) {
            $config = json_decode($row['room_scenes'], true);
            if (isset($config['scenes'])) {
                foreach ($config['scenes'] as &$scene) {
                    $scene['image'] = '';
                }
                unset($scene);
                $update->execute([json_encode($config), $row['resource_id']]);
            }
        }
        $db->exec('ALTER TABLE oc_resources MODIFY room_scenes TEXT NULL');
        SimpleORMap::expireTableScheme();
    }
}
