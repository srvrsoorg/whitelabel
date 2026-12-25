<template>
  <div class="flex min-w-0 items-center gap-3">
    <span class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-sm border border-line bg-white" v-tooltip="provider?.title">
      <img v-if="provider" :src="provider.logo" :alt="provider.title" class="h-auto w-5" />
      <Icon v-else name="server" :size="18" class="text-neutral-500" />
    </span>
    <div class="min-w-0 space-y-0.5">
      <router-link
        :to="{ name: 'customerServer', params: { server: server.id } }"
        class="block max-w-full truncate rounded-sm font-medium text-foreground outline-none hover:text-brand-text hover:underline focus-visible:ring-2 focus-visible:ring-brand"
        v-tooltip="server.name"
      >
        {{ server.name }}
      </router-link>
      <div class="flex items-center gap-1 font-mono text-xs text-muted-fg">
        {{ server.ip || "-" }}
        <button
          v-if="server.ip"
          type="button"
          aria-label="Copy IP address"
          class="flex h-5 w-5 items-center justify-center rounded-sm hover:bg-muted hover:text-foreground"
          @click="copyToClipboard(server.ip)"
        >
          <Icon name="copy" :size="12" />
        </button>
      </div>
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
  },
};
</script>
