<?php
/** Standalone regression check: php tests/unit/scheduler_workflow.php */
namespace Opencast\Models\REST {
    // Isolate the client adapter from network and Stud.IP configuration.
    class RestClient
    {
        public $opencastApi;
    }
}

namespace {
    require __DIR__ . '/../../lib/Models/REST/SchedulerClient.php';
    require __DIR__ . '/../../lib/Models/REST/RoomSceneMapping.php';

    $recordings = new class {
        public $args;
        public $code = 200;

        public function updateRecording(...$args)
        {
            $this->args = $args;
            return ['code' => $this->code];
        }
    };
    $client = (new ReflectionClass(\Opencast\Models\REST\SchedulerClient::class))->newInstanceWithoutConstructor();
    $client->opencastApi = (object) ['recordings' => $recordings];
    $properties = "ptz.scene=board\n";
    $agent = "org.opencastproject.workflow.config.ptz.scene=board\n";
    if (!$client->updateEventWithRoomScene('event', 'board', 'ptz.scene')
        || $recordings->args[6] !== $properties || $recordings->args[7] !== $agent) {
        throw new RuntimeException('Workflow properties were not forwarded on initial scheduling');
    }
    if (!$client->updateEventWithRoomScene('event', 'board', 'ptz.scene', 1000, 2000, 'agent', "event.title=Lecture\n")
        || $recordings->args !== ['event', 1000, 2000, 'agent', '', '', $properties, "event.title=Lecture\n" . $agent]) {
        throw new RuntimeException('Scene workflow properties were lost on schedule update');
    }
    $client->updateEventWithRoomScene('event', null, 'ptz.scene', 1000, 2000, 'agent', "event.title=Lecture\n");
    if ($recordings->args[6] !== '' || $recordings->args[7] !== "event.title=Lecture\n") {
        throw new RuntimeException('Scheduling without scenes changed the agent parameters');
    }
    $client->updateEventWithRoomScene('event', null, 'ptz.scene', 0, 0, '', 'event.title=Lecture');
    if ($recordings->args[7] !== 'event.title=Lecture') {
        throw new RuntimeException('Empty scene mapping modified existing parameters');
    }
    foreach ([["board\nother=true", 'ptz.scene'], ['board', "scene\ninjected"]] as [$scene, $parameter]) {
        try {
            $client->updateEventWithRoomScene('event', $scene, $parameter);
            throw new RuntimeException('Invalid scene transport was accepted');
        } catch (InvalidArgumentException $exception) {
            // Expected.
        }
    }
    $recordings->code = 400;
    if ($client->updateEventWithRoomScene('event', 'board', 'ptz.scene')) {
        throw new RuntimeException('Failed scene transfer was reported as successful');
    }
    echo "Scheduler workflow regression checks passed.\n";
}
