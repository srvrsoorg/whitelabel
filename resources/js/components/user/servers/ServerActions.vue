<template>
  <div
    :class="
      showLabels
        ? 'grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_2.5rem] gap-2'
        : 'flex items-center gap-1.5'
    "
  >
    <router-link
      :to="{ name: 'customerServer', params: { server: server.id } }"
      :aria-label="showLabels ? null : 'Server Details'"
      v-tooltip="showLabels ? '' : 'Server Details'"
      :class="buttonClass"
    >
      <Icon name="view" :class="iconClass" />
      <span v-if="showLabels">Details</span>
    </router-link>
    <button
      v-if="server.agent_status === '0'"
      type="button"
      :disabled="reconnecting"
      :aria-label="showLabels ? null : 'Reconnect'"
      v-tooltip="showLabels ? '' : 'Reconnect'"
      :class="buttonClass"
      @click="$emit('reconnect')"
    >
      <Icon name="reconnect" :class="iconClass" />
      <span v-if="showLabels">Reconnect</span>
    </button>
    <button
      v-else-if="server.agent_status === '1'"
      type="button"
      :aria-label="showLabels ? null : 'Server Panel'"
      v-tooltip="showLabels ? '' : 'Server Panel'"
      :class="[buttonClass, '!bg-brand/10 !text-brand-text hover:!bg-brand/20']"
      @click="$emit('open')"
    >
      <Icon name="panel" :class="iconClass" />
      <span v-if="showLabels">Server Panel</span>
    </button>
    <router-link
      v-else
      :to="{ name: 'InstallationStatus', params: { server: server.id } }"
      aria-label="Installation Status"
      v-tooltip="'Installation Status'"
      :class="buttonClass"
    >
      <Icon name="installing" :class="iconClass" />
      <span v-if="showLabels">Status</span>
    </router-link>
    <button
      type="button"
      aria-label="Delete"
      v-tooltip="'Delete'"
      :class="[buttonClass, 'btn-row-danger']"
      @click="$emit('remove')"
    >
      <Icon name="delete" />
    </button>
  </div>
</template>

<script>
export default {
  name: "ServerActions",
  props: {
    server: {
      type: Object,
      required: true,
    },
    reconnecting: {
      type: Boolean,
      default: false,
    },
    showLabels: {
      type: Boolean,
      default: false,
    },
  },
  emits: ["open", "reconnect", "remove"],
  computed: {
    buttonClass() {
      return ["btn-row", this.showLabels ? "!h-10" : "w-8"];
    },
    // On very small phones there is only room for the text.
    iconClass() {
      return { "max-[359px]:hidden": this.showLabels };
    },
  },
};
</script>
