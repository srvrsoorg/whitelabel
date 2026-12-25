<template>
  <div :class="['flex items-center gap-3', showLabels ? 'flex-wrap' : '']">
    <button
      v-if="server.agent_status === '0'"
      type="button"
      :disabled="reconnecting"
      :aria-label="showLabels ? null : 'Reconnect'"
      v-tooltip="showLabels ? '' : 'Reconnect'"
      :class="[buttonClass, 'bg-blue-50 disabled:opacity-60', isLightColor ? 'text-blue-700' : 'text-blue-500']"
      @click="$emit('reconnect')"
    >
      <span class="material-symbols-outlined text-[20px] -rotate-45">link</span>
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
      <span class="material-symbols-outlined text-[20px]">readiness_score</span>
      <span v-if="showLabels">Server Panel</span>
    </button>
    <router-link
      v-else
      :to="{ name: 'InstallationStatus', params: { server: server.id } }"
      :aria-label="showLabels ? null : 'Installation Status'"
      v-tooltip="showLabels ? '' : 'Installation Status'"
      :class="[buttonClass, brandClass]"
    >
      <span class="material-symbols-outlined text-[20px]">readiness_score</span>
      <span v-if="showLabels">Installation Status</span>
    </router-link>
    <button
      type="button"
      :aria-label="showLabels ? null : 'Delete'"
      v-tooltip="showLabels ? '' : 'Delete'"
      :class="[buttonClass, 'bg-red-50', isLightColor ? 'text-red-700' : 'text-red-500']"
      @click="$emit('remove')"
    >
      <span class="material-symbols-outlined text-[20px]">delete</span>
      <span v-if="showLabels">Delete</span>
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
        "inline-flex items-center justify-center gap-1.5 rounded-md text-sm font-medium",
        this.showLabels ? "flex-1 px-3 py-2.5 whitespace-nowrap" : "p-1.5",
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
