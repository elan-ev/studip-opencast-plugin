<?php

namespace Opencast\Routes\Schedule;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Opencast\Errors\Error;
use Opencast\OpencastTrait;
use Opencast\OpencastController;
use Opencast\Models\ScheduleHelper;
use Opencast\Providers\Perm;

class ScheduleBulk extends OpencastController
{
    use OpencastTrait;

    public function __invoke(Request $request, Response $response, $args)
    {
        global $user;

        $course_id = $args['course_id'];

        $json = $this->getRequestData($request);
        $termin_ids = isset($json['termin_ids']) ? $json['termin_ids'] : [];
        $action = isset($json['action']) ? $json['action'] : null;
        $available_actions = ['schedule', 'unschedule', 'update', 'live'];
        if (empty($course_id) || empty($action) || !in_array($action, $available_actions)) {
            throw new Error('Es fehlen Parameter!', 422);
        }

        if (!Perm::schedulingAllowed($course_id, $user->id)) {
            throw new \AccessDeniedException();
        }

        $message_type = 'success';
        $message_text = _('Die angeforderte Massenaktion wurde ausgeführt.');
        $errors = [];

        // try to set higher time limit to prevent breaking the bulk update in the middle of it
        set_time_limit(1800);
        foreach ($termin_ids as $termin_id) {
            $result = false;
            try {
                switch ($action) {
                    case 'live':
                        $result = ScheduleHelper::scheduleEventForSeminar($course_id, $termin_id, true, null, false, $json['room_scenes'][$termin_id] ?? []);
                        break;
                    case 'schedule':
                        $result = ScheduleHelper::scheduleEventForSeminar($course_id, $termin_id, false, null, false, $json['room_scenes'][$termin_id] ?? []);
                        break;
                    case 'unschedule':
                        $result = !ScheduleHelper::hasScheduledRecordingsForDate($course_id, $termin_id)
                            || ScheduleHelper::deleteEventForSeminar($course_id, $termin_id);
                        break;
                    case 'update':
                        $result = ScheduleHelper::updateEventForSeminar($course_id, $termin_id, null, null, true, true);
                        break;
                }
            } catch (\InvalidArgumentException $exception) {
                $result = false;
            }
            if (!$result) {
                $date = new \CourseDate($termin_id);
                $date_text = $date->getFullname('include-room');
                $errors[$termin_id] = $date_text;
            }
        }

        if ($action == 'schedule' || $action == 'live') {
            ScheduleHelper::sendRecordingNotifications($course_id);
        }

        if (!empty($errors)) {
            $message_type = count($errors) == count($termin_ids) ? 'error' : 'warning';
            $message_text = count($errors) == count($termin_ids)
                ? _('Die angeforderte Massenaktion ist fehlgeschlagen.')
                : _('Die angeforderte Massenaktion wurde mit einigen Fehlern ausgeführt.');
        }

        return $this->createResponse(
            [
                'message' => [
                    'type' => $message_type,
                    'text' => $message_text
                ]
            ],
            $response->withStatus(201)
        );
    }
}
