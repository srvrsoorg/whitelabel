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
      :aria-label="showLabels ? null : $t('Server Details')"
      v-tooltip="showLabels ? '' : $t('Server Details')"
      :class="buttonClass"
    >
      <Icon name="view" :class="iconClass" />
      <span v-if="showLabels">{{ $t("Details") }}</span>
    </router-link>
    <button
      v-if="server.agent_status === '0'"
      type="button"
      :disabled="reconnecting"
      :aria-label="showLabels ? null : $t('Reconnect')"
      v-tooltip="showLabels ? '' : $t('Reconnect')"
      :class="buttonClass"
      @click="$emit('reconnect')"
    >
      <Icon name="reconnect" :class="iconClass" />
      <span v-if="showLabels">{{ $t("Reconnect") }}</span>
    </button>
    <button
      v-else-if="server.agent_status === '1'"
      type="button"
      :aria-label="showLabels ? null : $t('Server Panel')"
      v-tooltip="showLabels ? '' : $t('Server Panel')"
      :class="[buttonClass, '!bg-brand/10 !text-brand-text hover:!bg-brand/20']"
      @click="$emit('open')"
    >
      <Icon name="panel" :class="iconClass" />
      <span v-if="showLabels">{{ $t("Server Panel") }}</span>
    </button>
    <router-link
      v-else
      :to="{ name: 'InstallationStatus', params: { server: server.id } }"
      :aria-label="$t('Installation Status')"
      v-tooltip="$t('Installation Status')"
      :class="buttonClass"
    >
      <Icon name="installing" :class="iconClass" />
      <span v-if="showLabels">{{ $t("Status") }}</span>
    </router-link>
    <button
      type="button"
      :aria-label="$t('Delete')"
      v-tooltip="$t('Delete')"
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
      return ["btn-row", this.showLabels ? "!h-auto min-h-10 !whitespace-normal px-1 py-1 text-center leading-tight" : "w-8"];
    },
    // On very small phones there is only room for the text.
    iconClass() {
      return { "max-[359px]:hidden": this.showLabels };
    },
  },
};
</script>
