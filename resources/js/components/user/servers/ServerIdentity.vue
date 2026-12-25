<template>
  <div class="flex items-center gap-3 min-w-0">
    <span class="relative flex h-2.5 w-2.5 flex-shrink-0" v-tooltip="status.label">
      <span
        :class="[
          'absolute inline-flex animate-ping h-full w-full rounded-full opacity-75',
          status.color,
        ]"
      ></span>
      <span
        :class="['relative inline-flex h-2.5 w-2.5 rounded-full', status.color]"
      ></span>
    </span>
    <img
      v-if="provider"
      :src="provider.logo"
      :alt="provider.title"
      class="w-7 h-auto flex-shrink-0"
      v-tooltip="provider.title"
    />
    <span v-else class="min-w-7">{{ server.provider_name }}</span>
    <div class="min-w-0">
      <button
        v-if="server.agent_status === '1'"
        type="button"
        @click="$emit('open')"
        class="max-w-full truncate block text-left text-[14px] font-medium"
        v-tooltip="server.name"
      >
        {{ server.name }}
      </button>
      <p
        v-else-if="server.agent_status === '0'"
        class="truncate text-[14px] font-medium"
        v-tooltip="server.name"
      >
        {{ server.name }}
      </p>
      <router-link
        v-else
        :to="{ name: 'InstallationStatus', params: { server: server.id } }"
        class="truncate block text-[14px] font-medium"
        v-tooltip="server.name"
      >
        {{ server.name }}
      </router-link>
      <span class="flex text-gray-500 py-0.5 items-center">
        {{ server.ip || "-" }}
        <button
          v-if="server.ip"
          type="button"
          aria-label="Copy IP address"
          @click="copyToClipboard(server.ip)"
          class="material-symbols-outlined text-blue-500 text-sm pl-1"
        >
          content_copy
        </button>
      </span>
      <p class="text-[#777A7E] truncate">{{ server.created_at || "-" }}</p>
    </div>
  </div>
</template>

<script>
import CloudLogos from "@/CloudProviders.js";

export default {
  name: "ServerIdentity",
  props: {
    server: {
      type: Object,
      required: true,
    },
  },
  emits: ["open"],
  computed: {
    provider() {
      return CloudLogos[this.server.provider_name];
    },
    status() {
      switch (this.server.agent_status) {
        case "1":
          return { label: "Connected", color: "bg-green-500" };
        case "0":
          return { label: "Disconnected", color: "bg-red-500" };
        case "failed":
          return { label: "Failed", color: "bg-red-500" };
        default:
          return { label: this.server.agent_status, color: "bg-gray-500" };
      }
    },
  },
};
</script>
