<template>
  <div class="flex min-w-0 items-center gap-3">
    <span class="flex h-9 w-9 flex-shrink-0 items-center justify-center" v-tooltip="provider?.title">
      <img v-if="provider" :src="provider.logo" :alt="provider.title" class="h-7 w-7" />
      <Icon v-else name="server" :size="20" class="text-muted-fg" />
    </span>
    <div class="min-w-0 space-y-0.5">
      <router-link
        :to="{ name: 'customerServer', params: { server: server.id } }"
        class="block max-w-full truncate rounded-sm font-medium text-foreground outline-none hover:text-brand-text hover:underline focus-visible:ring-2 focus-visible:ring-brand"
        v-tooltip="server.name"
      >
        {{ server.name }}
      </router-link>
      <div :class="['flex items-center gap-1 text-xs text-muted-fg', { 'font-mono': serverIp(server) }]">
        {{ serverIp(server) || $t("No IP address yet") }}
        <button
          v-if="serverIp(server)"
          type="button"
          :aria-label="$t('Copy IP address')"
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
