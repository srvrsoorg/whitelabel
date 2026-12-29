<template>
  <section class="panel">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="settop_component" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Details") }}</h2>
    </div>
    <dl class="grid gap-x-6 gap-y-5 p-5 min-[400px]:grid-cols-2 lg:grid-cols-3">
      <div v-for="item in details" :key="item.label" class="min-w-0 text-sm">
        <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
        <dd class="mt-1 flex h-6 items-center gap-2 font-medium">
          <img v-if="item.logo" :src="item.logo" alt="" class="h-5 w-auto flex-shrink-0" />
          <span class="skel truncate" v-tooltip="item.value">{{ item.value || "-" }}</span>
          <button
            v-if="item.copy && item.value"
            type="button"
            :aria-label="$t('Copy {name}', { name: $t(item.label) })"
            class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-sm text-muted-fg hover:bg-muted hover:text-foreground"
            @click="copyToClipboard(item.value)"
          >
            <Icon name="copy" :size="13" />
          </button>
        </dd>
      </div>
    </dl>
  </section>
</template>

<script>
import CloudProviders from "@/CloudProviders.js";
import CloudServices from "@/Services.js";

export default {
  name: "AdminServerDetails",
  props: {
    server: { type: Object, default: null },
  },
  computed: {
    details() {
      const server = this.server ?? {};
      const provider = CloudProviders[server.provider_name];
      const service = CloudServices[server.web_server];
      return [
        { label: "IP Address", value: server.ip, copy: true },
        ...(server.hostname && server.hostname === server.name ? [] : [{ label: "Hostname", value: server.hostname }]),
        { label: "User", value: server.user?.name },
        { label: "Email", value: server.user?.email, copy: true },
        { label: "Cloud Provider", value: provider?.title, logo: provider?.logo },
        { label: "Web Server", value: service?.title, logo: service?.logo },
        {
          label: "Operating System",
          value: server.version ? this.operatingSystem : null,
          logo: server.version ? "/service/ubuntu.png" : null,
        },
      ];
    },
    operatingSystem() {
      const { operating_system: name, version } = this.server;
      if (!name) return `Ubuntu ${version}`;
      // The name often has the version in it already, such as "Ubuntu 24.04.5 LTS".
      return name.includes(version) ? name : `${name} ${version}`;
    },
  },
};
</script>
