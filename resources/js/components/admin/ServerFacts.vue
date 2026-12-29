<template>
  <dl class="grid gap-x-4 gap-y-3 border-t border-line px-5 py-4 sm:grid-cols-2 sm:gap-y-5 xl:flex">
    <div
      v-for="item in facts"
      :key="item.label"
      class="flex min-w-0 items-center justify-between gap-4 text-sm sm:block xl:flex-1"
    >
      <dt class="text-muted-fg">{{ $t(item.label) }}</dt>
      <dd class="flex min-h-6 min-w-0 items-center gap-2 font-medium sm:mt-1">
        <Skeleton v-if="!server" class="w-28" />
        <template v-else>
          <img v-if="item.logo" :src="item.logo" alt="" class="h-4 w-4 flex-shrink-0 object-contain" />
          <Icon v-else-if="item.icon" :name="item.icon" class="text-muted-fg" />
          <span class="min-w-0 break-words">{{ item.value || "-" }}</span>
        </template>
      </dd>
    </div>
  </dl>
</template>

<script>
import { language } from "@/language";
import Services from "@/Services.js";

export default {
  name: "ServerFacts",
  props: {
    server: { type: Object, default: null },
  },
  computed: {
    facts() {
      const server = this.server ?? {};
      const service = Services[server.web_server];
      return [
        { label: "Location", icon: "location_on", value: this.country },
        { label: "Operating System", logo: server.version && "/logo/ubuntu.svg", value: this.operatingSystem },
        { label: "Web Server", logo: service?.logo, value: service?.title },
        { label: "Created At", icon: "calendar", value: this.formatDate(server.created_at) },
        ...(server.hostname && server.hostname !== server.name ? [{ label: "Hostname", icon: "dns", value: server.hostname }] : []),
      ];
    },
    country() {
      const code = this.server?.country_code;
      try {
        return code && new Intl.DisplayNames([language.value], { type: "region" }).of(code);
      } catch {
        // Not a country code: shown as it is.
        return code;
      }
    },
    operatingSystem() {
      const { operating_system: name, version } = this.server ?? {};
      if (!version) return "";
      if (!name) return `Ubuntu ${version}`;
      // The name often has the version in it already, such as "Ubuntu 24.04.5 LTS".
      return name.includes(version) ? name : `${name} ${version}`;
    },
  },
};
</script>
