<template>
    <div>
        <table v-if="schedule_list.length" class="default oc--schedule-list">
            <colgroup>
                <col style="width: 2%">
                <col style="width: 30%">
                <template v-if="allow_schedule_alternate">
                    <col style="width: 25%">
                    <col style="width: 25%">
                </template>
                <template v-else>
                    <col style="width: 50%">
                </template>
                <col style="width: 5%">
                <col style="width: 13%">
            </colgroup>
            <thead>
                <tr>
                    <th></th>
                    <th>{{ $gettext('Termin') }}</th>
                    <template v-if="allow_schedule_alternate">
                        <th>{{ $gettext('Aufzeichnungszeitraum') }}</th>
                    </template>
                    <th>{{ $gettext('Titel') }}</th>
                    <th class="oc-schedule-status">{{ $gettext('Status') }}</th>
                    <th class="oc-schedule-actions">{{ $gettext('Aktionen') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(date, index) in schedule_list" :key="index">
                    <td>
                        <input
                            type="checkbox"
                            :ref="setBulkRef"
                            :id="`dates[${date.termin_id}`"
                            :value="date.termin_id"
                            :data-index="index"
                            :disabled="!date.allow_bulk || isActionRunning(date.termin_id)"
                        >
                    </td>
                    <td>{{ date.termin_title }}</td>
                    <template v-if="allow_schedule_alternate && date?.recording_period">
                        <template v-if="typeof date.recording_period === 'string'">
                            <td><span style="color: lightgray">{{ date.recording_period }}</span></td>
                        </template>
                        <template v-else>
                            <td class="oc-schedule-slider">
                                <div class="slider-text">
                                    {{ getSliderText(date.recording_period.start, date.recording_period.end) }}
                                </div>
                                <StudipSlider
                                    :value="[date.recording_period.start, date.recording_period.end]"
                                    @sliderChanged="getSliderValue"
                                    :callbackParams="{
                                        index: index,
                                    }"
                                    :id="`schedule_slider_${index}`"
                                    :min="date.recording_period.range_start"
                                    :max="date.recording_period.range_end"
                                    :step="5"
                                    :tooltips="false"
                                />
                            </td>
                        </template>
                    </template>
                    <td>
                        {{ date.title }}
                        <form v-if="date.actions?.schedule && date.scene_resources?.length" class="default" @submit.prevent>
                            <fieldset v-for="resource in date.scene_resources" :key="resource.resource_id" class="oc-room-scenes">
                                <legend>{{ $gettext('Raumszene') }}: {{ resource.name }}</legend>
                                <label>
                                    <input type="radio" :name="`scene-${date.termin_id}-${resource.resource_id}`" value=""
                                        :checked="!selectedScenes[date.termin_id]?.[resource.resource_id]"
                                        @change="selectScene(date.termin_id, resource.resource_id, '')"
                                        :disabled="isActionRunning(date.termin_id)">
                                    {{ $gettext('Standard verwenden') }} ({{ resource.config.scenes.find(scene => scene.id === resource.config.default)?.title }})
                                </label>
                                <label v-for="scene in resource.config.scenes" :key="scene.id" class="oc-room-scene">
                                    <input type="radio" :name="`scene-${date.termin_id}-${resource.resource_id}`" :value="scene.id"
                                        :checked="selectedScenes[date.termin_id]?.[resource.resource_id] === scene.id"
                                        @change="selectScene(date.termin_id, resource.resource_id, scene.id)"
                                        :disabled="isActionRunning(date.termin_id)">
                                    <span>{{ scene.title }}</span>
                                    <img v-if="scene.image" :src="sceneImageUrl(resource.resource_id, scene.id)" :alt="scene.title" loading="lazy" referrerpolicy="no-referrer">
                                </label>
                            </fieldset>
                        </form>
                    </td>
                    <td class="oc-schedule-status">
                        <span v-if="date.status?.info" :title="date.status.title" :class="[date.status?.info_class]">{{ date.status.info }}</span>
                        <StudipIcon v-else :shape="date.status.shape" :role="date.status.role" :title="date.status.title"/>
                    </td>
                    <td class="oc-schedule-actions">
                        <div class="oc-schedule-action-item-wrapper">
                            <span
                                v-if="isActionRunning(date.termin_id)"
                                class="oc-schedule-spinner progress-indicator-wrapper"
                                :title="$gettext('Vorgang wird bearbeitet...')"
                            >
                                <span class="progress-indicator"></span>
                            </span>
                            <template v-for="(action, index) in date.actions" :key="index">
                                <a
                                    v-if="index != 'expire' && !isActionRunning(date.termin_id)"
                                    href="#"
                                    @click.stop="performAction($event, index, date.termin_id)"
                                    class="oc-schedule-action-item"
                                >
                                    <StudipIcon v-if="index != 'scheduleLive'" :shape="action.shape" :role="action.role" :title="action?.title ? action.title : ''"/>
                                    <span v-else style="font-weight: bold" :title="action?.title ? action.title : ''">
                                        {{ action.info }}
                                    </span>
                                </a>
                                <StudipIcon
                                    v-else-if="index != 'scheduleLive'"
                                    :shape="action.shape"
                                    :role="isActionRunning(date.termin_id) ? 'inactive' : action.role"
                                    :title="action?.title ? action.title : ''"
                                    class="oc-schedule-action-item"
                                />
                                <span
                                    v-else
                                    class="oc-schedule-action-item"
                                    :class="{ 'oc-schedule-action-item-inactive': isActionRunning(date.termin_id) }"
                                    :title="action?.title ? action.title : ''"
                                >
                                    {{ action.info }}
                                </span>
                            </template>
                        </div>
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td class="thead"><input type="checkbox" ref="checkall" id="checkall" @click="bulkSelection($event)" :disabled="bulkActionRunning"></td>
                    <td class="thead" :colspan="allow_schedule_alternate ? 6 : 5">
                        <select v-model="bulkAction" :disabled="bulkActionRunning">
                            <option value="" disabled selected>{{ $gettext('Bitte wählen Sie eine Aktion.') }}</option>
                            <option v-for="(opt, i) in get_bulk_actions" :key="i" :value="opt.value">
                                {{ opt.text }}
                            </option>
                        </select>
                        <StudipButton
                            icon="accept"
                            type="button"
                            @click.prevent.stop="performBulkAction"
                            :disabled="bulkActionRunning">
                            <span>{{ $gettext('Übernehmen') }}</span>
                        </StudipButton>
                        <StudipButton icon="cancel" type="button" @click.prevent.stop="resetBulk" :disabled="bulkActionRunning">
                            <span>{{ $gettext('Abbrechen') }}</span>
                        </StudipButton>
                    </td>
                </tr>
            </tfoot>
        </table>
        <MessageBox v-else-if="!schedule_loading" type="info">
            {{ $gettext('Es gibt bisher keine Termine.') }}
        </MessageBox>
        <ScheduleLoading v-else :allow_schedule_alternate="allow_schedule_alternate"/>
    </div>
</template>

<script>
import { mapGetters } from "vuex";
import MessageBox from '@/components/MessageBox.vue';
import StudipIcon from '@studip/StudipIcon.vue';
import StudipSlider from '@studip/StudipSlider.vue';
import StudipButton from '@studip/StudipButton.vue';
import ScheduleLoading from "@/components/Schedule/ScheduleLoading";

export default {
    name: "ScheduleList",

    components: {
        MessageBox,
        StudipIcon,
        StudipSlider,
        StudipButton,
        ScheduleLoading
    },

    data() {
        return {
            selectedScenes: {},
            sliderRefs: [],
            bulkRefs: [],
            bulkAction: '',
            refreshTimeout: null,
            bulkActionRunning: false,
            runningActions: {}
        }
    },

    computed: {
        ...mapGetters(["schedule_list", "livestream_available", "allow_schedule_alternate", "cid", 'schedule_loading']),

        get_bulk_actions() {
            let bulk_actions = [];
            bulk_actions.push({value: 'schedule', text: this.$gettext('Aufzeichnungen planen')});

            if (this.livestream_available) {
                bulk_actions.push({value: 'live', text: this.$gettext('LIVE-Aufzeichnungen planen')});
            }

            bulk_actions.push(
                {value: 'update', text: this.$gettext('Aufzeichnungen aktualisieren')},
                {value: 'unschedule', text: this.$gettext('Aufzeichnungen stornieren')}
            );

            return bulk_actions;
        }
    },

    methods: {
        sceneImageUrl(resourceId, sceneId) {
            return window.OpencastPlugin.API_URL.replace(/\/$/, '')
                + '/room-scenes/' + encodeURIComponent(resourceId) + '/' + encodeURIComponent(sceneId) + '/image';
        },
        selectScene(terminId, resourceId, scene) {
            this.selectedScenes[terminId] = { ...this.selectedScenes[terminId], [resourceId]: scene };
        },
        performBulkAction() {
            if (!this.cid) {
                // This should not have happened, if so, we do nothing.
                this.addMesssage('error', this.$gettext('Es ist ein Fehler aufgetreten'), true);
                console.log('There is no cid!');
                return;
            }
            if (this.bulkAction == '') {
                this.addMesssage('error', this.$gettext('Es ist ein Fehler aufgetreten'), true);
                console.log('No action available!');
                return;
            }

            let selected_refs = this.bulkRefs.filter((ref) => {
                return !ref.disabled && ref.checked;
            });
            if (!selected_refs.length) {
                this.addMesssage('error', this.$gettext('Es ist ein Fehler aufgetreten'), true);
                console.log('No Selected items!');
                return;
            }
            let termin_ids = selected_refs.map(ref => ref.value);
            let params = {
                action: this.bulkAction,
                termin_ids: termin_ids,
                room_scenes: this.selectedScenes,
            };

            this.$store.dispatch('clearMessages');
            this.bulkActionRunning = true;
            termin_ids.forEach((termin_id) => this.setActionRunning(termin_id, true));
            this.$store.dispatch('bulkScheduling', params).then(({ data }) => {
                return this.reloadScheduleListWithMessage(data?.message);
            }).catch(() => {
                return this.reloadScheduleListWithMessage({
                    type: 'error',
                    text: this.$gettext('Es ist ein Fehler aufgetreten')
                });
            }).finally(() => {
                this.bulkActionRunning = false;
                termin_ids.forEach((termin_id) => this.setActionRunning(termin_id, false));
            });

        },

        resetBulk() {
            if (this.bulkActionRunning) {
                return;
            }

            this.bulkAction = '';
            this.$refs.checkall.checked = false;
            this.performBulkSelection(false);
        },

        bulkSelection(event) {
            let state = event.target.checked;
            this.performBulkSelection(state);
        },

        performBulkSelection(state) {
            this.bulkRefs.forEach((el) => {
                if (el.disabled == false) {
                    el.checked = state;
                }
            });
        },

        setBulkRef(el) {
            let element_index = el?.dataset?.index ? el.dataset.index : false;
            if (element_index) {
                let existing_ref = this.bulkRefs.find((ref) => {
                    return ref?.dataset?.index && ref.dataset.index == element_index;
                });
                if (!existing_ref) {
                    this.bulkRefs.push(el);
                }
            }
        },

        performAction(event, dispatchAction, termin_id) {
            if (event) {
                event.preventDefault();
            }

            if (this.isActionRunning(termin_id)) {
                return;
            }

            if (!this.cid) {
                // This should not have happened, if so, we do nothing.
                this.addMesssage('error', this.$gettext('Es ist ein Fehler aufgetreten'), true);
                console.log('There is no cid!');
                return;
            }

            if (!Object.keys(this.$store._actions).includes(dispatchAction)) {
                this.addMesssage('error', this.$gettext('Es ist ein Fehler aufgetreten'), true);
                console.log('No action available!');
                return;
            }

            if (dispatchAction == 'unschedule' && !confirm(
                    this.$gettext('Sind Sie sicher, dass Sie die geplante Aufzeichnung entfernen möchten?')
            )) {
                return;
            }

            this.$store.dispatch('clearMessages');
            this.setActionRunning(termin_id, true);
            const params = ['schedule', 'scheduleLive'].includes(dispatchAction)
                ? { termin_id, room_scenes: this.selectedScenes[termin_id] ?? {} }
                : termin_id;
            this.$store.dispatch(dispatchAction, params).then(({ data }) => {
                let message = data?.message;

                if (data?.message && dispatchAction != 'unschedule') {
                    return this.reloadScheduleListWithMessage(message);
                }

                if (dispatchAction == 'unschedule') {
                    message = {
                        type: 'success',
                        text: this.$gettext('Die geplante Aufzeichnung wurde entfernt.')
                    };
                }

                return this.reloadScheduleListWithMessage(message);
            }).catch(() => {
                return this.reloadScheduleListWithMessage({
                    type: 'error',
                    text: this.$gettext('Es ist ein Fehler aufgetreten')
                });
            }).finally(() => {
                this.setActionRunning(termin_id, false);
            });
        },

        isActionRunning(termin_id) {
            return !!this.runningActions[termin_id];
        },

        setActionRunning(termin_id, running) {
            if (running) {
                this.runningActions = {
                    ...this.runningActions,
                    [termin_id]: true
                };
                return;
            }

            let runningActions = {...this.runningActions};
            delete runningActions[termin_id];
            this.runningActions = runningActions;
        },

        reloadScheduleListWithMessage(message) {
            return this.$store.dispatch('getScheduleList').then(() => {
                if (message) {
                    this.addMesssage(message.type, message.text, true);
                }
            });
        },

        getSliderValue(args) {
            this.schedule_list[args.index]['recording_period']['start'] = parseInt(args.value[0]);
            this.schedule_list[args.index]['recording_period']['end'] = parseInt(args.value[1]);

            let params = {
                termin_id: this.schedule_list[args.index]['termin_id'],
                start: this.schedule_list[args.index]['recording_period']['start'],
                end: this.schedule_list[args.index]['recording_period']['end'],
            }
            this.$store.dispatch('updateRecordingPeriod', params).then(({ data }) => {
                this.addMesssage(data.message.type, data.message.text, true);
            });
        },

        getSliderText(start, end) {
            let start_int = parseInt(start);
            let end_int = parseInt(end);
            if (!start_int || !end_int) {
                return '';
            }
            return  Math.floor(start_int / 60).toString().padStart(2, '0')
                    + ':' + (start_int - Math.floor(start_int / 60) * 60).toString().padStart(2, '0')
                    + ' - ' + Math.floor(end_int / 60).toString().padStart(2, '0')
                    + ':' + (end_int - Math.floor(end_int / 60) * 60).toString().padStart(2, '0') ;
        },

        addMesssage(type, text, is_new = true) {
            if (is_new) {
                this.$store.dispatch('clearMessages');
            }
            this.$store.dispatch('addMessage', {
                'type': type,
                'text': text
            });
        },

        initLivestreamRefreshTimer() {
            let nearest_refresh_time = 0;
            for (let date of this.schedule_list) {
                if (date?.status?.referesh_at) {
                    let refresh_at = parseInt(date.status.referesh_at);
                    if (nearest_refresh_time == 0 || nearest_refresh_time > refresh_at) {
                        nearest_refresh_time = refresh_at;
                    }
                }
            }
            if (nearest_refresh_time == 0) {
                if (this.refreshTimeout != null) {
                    window.clearTimeout(this.refreshTimeout);
                    this.refreshTimeout = null;
                }
                return;
            }
            let now = (new Date()).getTime();
            let timeout = (nearest_refresh_time * 1000) - now;
            this.refreshTimeout = setTimeout(() => {
                this.$store.dispatch('getScheduleList');
            }, timeout);
        }
    },

    mounted () {
        this.initLivestreamRefreshTimer();
    },

    updated () {
        this.initLivestreamRefreshTimer();
    },

    beforeDestroy() {
        if (this.refreshTimeout != null) {
            window.clearTimeout(this.refreshTimeout);
        }
    },
}
</script>

<style scoped>
.oc-room-scenes { margin-top: 0.75em; }
.oc-room-scenes label { display: block; margin: 0.5em 0; }
.oc-room-scene img { display: block; max-width: 220px; max-height: 130px; margin: 0.25em 0 0.5em 1.5em; }
</style>
