<?php

class AddRoomScenes extends Migration
{
    public function description()
    {
        return 'Add room scenes and selected recording scene';
    }

    public function up()
    {
        DBManager::get()->exec("ALTER TABLE oc_resources ADD room_scenes TEXT NULL");
        DBManager::get()->exec("ALTER TABLE oc_scheduled_recordings ADD room_scene VARCHAR(128) NULL");
        SimpleORMap::expireTableScheme();
    }

    public function down()
    {
        DBManager::get()->exec("ALTER TABLE oc_scheduled_recordings DROP room_scene");
        DBManager::get()->exec("ALTER TABLE oc_resources DROP room_scenes");
        SimpleORMap::expireTableScheme();
    }
}
