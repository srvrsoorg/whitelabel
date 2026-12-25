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
      <router-link
        :to="{ name: detailsRoute, params: { server: server.id } }"
        :class="[
          'block max-w-full truncate text-[14px] font-medium hover:underline',
          isLightColor ? 'text-custom-700' : 'text-custom-500',
        ]"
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
  computed: {
    provider() {
      return CloudLogos[this.server.provider_name];
    },
    detailsRoute() {
      return ["0", "1"].includes(this.server.agent_status)
        ? "customerServer"
        : "InstallationStatus";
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
