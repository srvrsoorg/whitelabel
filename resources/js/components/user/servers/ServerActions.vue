<template>
  <div
    :class="
      showLabels
        ? 'grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_2.5rem] gap-2'
        : 'flex items-center gap-2'
    "
  >
    <router-link
      :to="{ name: 'customerServer', params: { server: server.id } }"
      :aria-label="showLabels ? null : 'Server Details'"
      v-tooltip="showLabels ? '' : 'Server Details'"
      :class="[buttonClass, brandClass]"
    >
      <span :class="iconClass">visibility</span>
      <span v-if="showLabels">Details</span>
    </router-link>
    <button
      v-if="server.agent_status === '0'"
      type="button"
      :disabled="reconnecting"
      :aria-label="showLabels ? null : 'Reconnect'"
      v-tooltip="showLabels ? '' : 'Reconnect'"
      :class="[buttonClass, 'bg-blue-50 disabled:opacity-60', isLightColor ? 'text-blue-700' : 'text-blue-500']"
      @click="$emit('reconnect')"
    >
      <span :class="[iconClass, '-rotate-45']">link</span>
      <span v-if="showLabels">Reconnect</span>
    </button>
    <button
      v-else-if="server.agent_status === '1'"
      type="button"
      :aria-label="showLabels ? null : 'Server Panel'"
      v-tooltip="showLabels ? '' : 'Server Panel'"
      :class="[buttonClass, brandClass]"
      @click="$emit('open')"
    >
      <span :class="iconClass">readiness_score</span>
      <span v-if="showLabels">Server Panel</span>
    </button>
    <router-link
      v-else
      :to="{ name: 'InstallationStatus', params: { server: server.id } }"
      aria-label="Installation Status"
      v-tooltip="'Installation Status'"
      :class="[buttonClass, brandClass]"
    >
      <span :class="iconClass">downloading</span>
      <span v-if="showLabels">Status</span>
    </router-link>
    <button
      type="button"
      aria-label="Delete"
      v-tooltip="'Delete'"
      :class="[buttonClass, 'bg-red-50', isLightColor ? 'text-red-700' : 'text-red-500']"
      @click="$emit('remove')"
    >
      <span class="material-symbols-outlined text-[20px]">delete</span>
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
      return [
        "inline-flex items-center justify-center gap-1.5 rounded-md text-sm font-medium whitespace-nowrap",
        this.showLabels ? "h-10" : "h-8 w-8 flex-shrink-0",
      ];
    },
    // On very small phones there is only room for the text.
    iconClass() {
      return [
        "material-symbols-outlined text-[20px]",
        { "max-[359px]:hidden": this.showLabels },
      ];
    },
    brandClass() {
      return [
        "bg-custom-50",
        this.isLightColor ? "text-custom-700" : "text-custom-500",
      ];
    },
  },
};
</script>
