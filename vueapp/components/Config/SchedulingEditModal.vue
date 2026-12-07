<template>
    <div>
        <StudipDialog
            :title="$gettext('Ressource bearbeiten')"
            :confirmText="$gettext('Akzeptieren')"
            :confirmClass="'accept'"
            :closeText="$gettext('Abbrechen')"
            :closeClass="'cancel'"
            height="650"
            width="650"
            @confirm="acceptChanges"
            @close="close"
        >
            <template v-slot:dialogContent>
                <form class="default" @submit.prevent="acceptChanges" ref="formRef">
                    <fieldset>
                        <label>
                            <span>{{ $gettext('Raum') }}</span>
                            <input type="text" disabled :value="editing_resource.name"/>
                        </label>

                        <label>
                            <span class="required">
                                {{ $gettext('Capture Agent') }}
                            </span>

                            <select v-model="selected_capture_agent" required>
                                <option :value="null" disabled>
                                    {{ $gettext('Bitte wählen Sie einen CA.') }}
                                </option>
                                <template v-for="(ca_obj, index) in filtered_capture_agents" :key="index">
                                    <optgroup style="font-weight:bold;" :label="`Server #${ca_obj.id}`">
                                        <option v-for="(capture_agent, calindex) in ca_obj.list"
                                            :key="calindex"
                                            :value="capture_agent"
                                            :disabled="capture_agent?.in_use && capture_agent !== selected_capture_agent"
                                        >
                                            {{ capture_agent.name }}
                                        </option>
                                    </optgroup>
                                </template>
                            </select>
                        </label>

                        <label>
                            <span>
                                {{ $gettext('Workflow') }}
                            </span>

                            <select v-model="editing_resource.workflow_id">
                                <option value="" disabled :selected="!editing_resource?.workflow_id">
                                    {{ $gettext('Bitte wählen Sie einen Workflow aus.') }}
                                </option>
                                <option v-for="workflow in compiledWDList(editing_resource)"
                                    :key="workflow.id"
                                    :value="workflow.id"
                                >
                                    {{ workflow.title }}
                                </option>
                            </select>
                        </label>

                        <label>
                            <span>
                                {{ $gettext('Livestream Workflow') }}
                            </span>

                            <select v-model="editing_resource.livestream_workflow_id">
                                <option value="" disabled :selected="!editing_resource?.livestream_workflow_id">
                                    {{ $gettext('Bitte wählen Sie einen Workflow aus.') }}
                                </option>
                                <option v-for="workflow in compiledWDList(editing_resource)"
                                    :key="workflow.id"
                                    :value="workflow.id"
                                >
                                    {{ workflow.title }}
                                </option>
                            </select>
                        </label>
                    </fieldset>
                    <fieldset>
                        <legend>{{ $gettext('Raumszenen') }}</legend>
                        <label>
                            <span class="required">{{ $gettext('Workflow-Parameter') }}</span>
                            <input v-model="editing_resource.room_scenes.parameter" required pattern="[a-zA-Z][a-zA-Z0-9_.-]{0,127}" maxlength="128">
                        </label>
                        <MessageBox v-if="imageError" type="error" @hide="imageError = ''">{{ imageError }}</MessageBox>
                        <p v-if="imagesLoading" role="status">{{ $gettext('Vorschaubild wird geladen …') }}</p>
                        <fieldset v-for="(scene, index) in editing_resource.room_scenes.scenes" :key="index">
                            <legend>{{ scene.title || $gettext('Neue Szene') }}</legend>
                            <label>
                                <span class="required">{{ $gettext('Technische Kennung') }}</span>
                                <input v-model="scene.id" required pattern="[a-zA-Z0-9_-]{1,128}" maxlength="128">
                            </label>
                            <label>
                                <span class="required">{{ $gettext('Titel') }}</span>
                                <input v-model="scene.title" required>
                            </label>
                            <label>
                                <span>{{ $gettext('Vorschaubild (optional)') }}</span>
                                <input type="file" accept="image/png,image/jpeg,image/webp"
                                    :disabled="imagesLoading > 0" @change="uploadImage($event, scene)">
                            </label>
                            <p>{{ $gettext('PNG, JPEG oder WebP, maximal 1 MiB und 4096 × 4096 Pixel.') }}</p>
                            <div v-if="scene.image" class="oc-scene-preview">
                                <img :src="scene.image" :alt="scene.title">
                                <StudipButton icon="trash" type="button" :disabled="imagesLoading > 0" @click="scene.image = ''">
                                    {{ $gettext('Vorschaubild löschen') }}
                                </StudipButton>
                            </div>
                            <label>
                                <input type="radio" name="default-scene" :value="scene.id"
                                    v-model="editing_resource.room_scenes.default" :required="true">
                                {{ $gettext('Standard-Szene') }}
                            </label>
                            <StudipButton type="button" icon="trash" :disabled="imagesLoading > 0" @click="removeScene(index)">{{ $gettext('Szene entfernen') }}</StudipButton>
                        </fieldset>
                        <StudipButton type="button" icon="add" @click="addScene">{{ $gettext('Szene hinzufügen') }}</StudipButton>
                    </fieldset>
                </form>
            </template>
        </StudipDialog>
    </div>
</template>

<script setup>
import StudipDialog from '@studip/StudipDialog';
import StudipButton from '@studip/StudipButton.vue';
import MessageBox from '@/components/MessageBox.vue';
import { useStore } from "vuex";
import { useGettext } from 'vue3-gettext';

import { ref, defineComponent, defineEmits, defineProps, computed } from 'vue';

const { $gettext } = useGettext();
const store = useStore();

defineOptions({ name: 'SchedulingEditModal' });

// const props = defineProps({
//     editing_resource: Object,
//     config_list: Object,
// });

const emit = defineEmits(['done', 'cancel']);

defineComponent({
    StudipDialog
});

const formRef = ref();
const imageError = ref('');
const imagesLoading = ref(0);

const config_list = computed(() => {
    return store.getters.config_list;
});

const editing_resource = computed(() => {
    return store.getters.schedulingEditResourceObj;
});

const resources = computed(() => {
    let resources = [];
    if (config_list.value?.scheduling?.resources) {
        resources = config_list.value.scheduling.resources;
    }
    return resources;
});

const editing_resource_index = computed(() => {
    return resources.value.findIndex(rs => rs.id === editing_resource.value.id);
});

const current_resource = computed(() => {
    return resources.value?.[editing_resource_index.value];
});

const capture_agents = computed(() => {
    let capture_agents = [];
    if (config_list.value?.scheduling?.capture_agents) {
        capture_agents = config_list.value.scheduling.capture_agents;
    }
    return capture_agents;
});

const filtered_capture_agents = computed(() => {
    let filtered_capture_agents = [];
    if (capture_agents.value) {
        let configs = capture_agents.value.map(ca => {return ca.config_id;})
                        .filter((item, i, ar) => ar.indexOf(item) === i);
        for (let ci = 0; ci < configs.length; ci++) {
            let ca_cat = capture_agents.value.filter(ca => ca.config_id == configs[ci]);
            if (ca_cat.length) {
                filtered_capture_agents.push({
                    id: configs[ci],
                    list: ca_cat
                });
            }
        }
    }
    return filtered_capture_agents;
});

const workflow_definitions = computed(() => {
    let workflow_definitions = [];
    if (config_list.value?.scheduling?.workflow_definitions) {
        workflow_definitions = config_list.value?.scheduling?.workflow_definitions;
    }
    return workflow_definitions;
});

const selected_capture_agent = computed({
    get: () => capture_agents.value.find(
        ca => ca.name == editing_resource.value?.capture_agent
            && ca.config_id == editing_resource.value?.config_id
    ) ?? null,
    set: capture_agent => assignCA(capture_agent),
});

const compiledWDList = (resource_obj) => {
    let workflows = [];
    let capture_agent_obj = capture_agents.value.filter(
        ca => ca.name == resource_obj.capture_agent && ca.config_id == resource_obj.config_id
    );
    if (capture_agent_obj.length) {
        let config_id = capture_agent_obj[0].config_id;
        workflows = workflow_definitions.value.filter(wd => wd.config_id == config_id);
    }
    return workflows;
};

const uploadImage = async (event, scene) => {
    const file = event.target.files?.[0];
    if (!file) {
        return;
    }
    imageError.value = '';
    imagesLoading.value++;
    try {
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 1024 * 1024) {
            throw new Error($gettext('Bitte ein PNG-, JPEG- oder WebP-Bild mit höchstens 1 MiB wählen.'));
        }
        const data = await new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = () => reject(new Error($gettext('Das Vorschaubild konnte nicht gelesen werden.')));
            reader.readAsDataURL(file);
        });
        await new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => image.naturalWidth <= 4096 && image.naturalHeight <= 4096
                ? resolve()
                : reject(new Error($gettext('Das Vorschaubild darf maximal 4096 × 4096 Pixel groß sein.')));
            image.onerror = () => reject(new Error($gettext('Die Datei ist kein gültiges Vorschaubild.')));
            image.src = data;
        });
        scene.image = data;
    } catch (error) {
        imageError.value = error.message;
    } finally {
        imagesLoading.value--;
        // Allow choosing the same file again after deleting or replacing it.
        event.target.value = '';
    }
};

const addScene = () => {
    editing_resource.value.room_scenes.scenes.push({ id: '', title: '', image: '' });
};

const removeScene = (index) => {
    const config = editing_resource.value.room_scenes;
    const [removed] = config.scenes.splice(index, 1);
    if (config.default === removed.id) {
        config.default = config.scenes[0]?.id ?? '';
    }
};

const acceptChanges = () => {
    if (imagesLoading.value || !formRef.value.reportValidity()) {
        return false;
    }

    // If there is no change, we close the modal!
    if (JSON.stringify(editing_resource.value) === JSON.stringify(current_resource.value)) {
        store.dispatch('closeSchedulingEditModal');
        return;
    }

    // As long as the changes are within the same config (server), it is possible to change CA and WFs
    if (parseInt(editing_resource.value.config_id, 10) === parseInt(current_resource.value.config_id, 10)
    ) {
        applyEditChanges();
        return;
    }

    // In case we hit here, that means capture agent and config (server) has been changed, so we open the confirmation modal.
    let confirmData = {
        title: $gettext('Änderungen bestätigen'),
        text: $gettext('Der Aufnahmeagent wurde geändert. Dadurch werden alle zukünftig zugewiesenen geplanten Aufnahmen für diesen Raum und diesen Aufnahmeagenten entfernt! Möchten Sie fortfahren?'),
        confirm: () => {
            applyEditChanges();
        },
        width: 545,
    }

    store.dispatch('openConfirmationModal', confirmData);
    store.dispatch('closeSchedulingEditModal', false);
    return;
};

const applyEditChanges = () => {
    if (!current_resource.value || !editing_resource.value) {
        // TODO: print the error via addMessage modal version.
        return;
    }
    // Make CA not in use!
    toggleCAOccupation(current_resource.value.capture_agent, current_resource.value.config_id, false);
    // Replace current resource with editing resource.
    Object.assign(current_resource.value, editing_resource.value);
    // Make CA in use!
    toggleCAOccupation(current_resource.value.capture_agent, current_resource.value.config_id, true);

    store.dispatch('toggleSchedulingUnsavedChanges', true);
    store.dispatch('closeSchedulingEditModal');
    store.dispatch('closeConfirmationModal');
}

const toggleCAOccupation = (capture_agent, config_id, status = true) => {
    let ca_index = capture_agents.value.findIndex(ca => ca.name == capture_agent && ca.config_id == config_id);
    if (ca_index != -1) {
        capture_agents.value[ca_index]['in_use'] = status;
    }
};

const assignCA = (capture_agent) => {
    if (capture_agent && capture_agents.value.includes(capture_agent)) {
        let current_ca = editing_resource.value.capture_agent;
        let current_config_id = editing_resource.value.config_id;
        toggleCAOccupation(current_ca, current_config_id, false);
        editing_resource.value.capture_agent = capture_agent.name;
        editing_resource.value.config_id = capture_agent.config_id;
        toggleCAOccupation(capture_agent.name, capture_agent.config_id, true);
    }
};

const close = () => {
    store.dispatch('closeSchedulingEditModal');
};
</script>

<style scoped>
.oc-scene-preview { margin-bottom: 1em; }
.oc-scene-preview img { display: block; max-width: 100%; max-height: 180px; margin-bottom: 0.5em; }
</style>
