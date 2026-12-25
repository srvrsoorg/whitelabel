<template>
  <div v-if="plan" class="text-gray-500 flex flex-wrap xl:flex-nowrap items-center justify-end xl:justify-start gap-x-2.5 whitespace-nowrap">
    <div
      v-for="item in items"
      :key="item.label"
      class="flex items-center gap-0.5"
      v-tooltip="item.label"
    >
      <span class="material-symbols-outlined text-[18px]">{{ item.icon }}</span>
      {{ item.value }}
    </div>
  </div>
  <span v-else>-</span>
</template>

<script>
export default {
  name: "ServerResources",
  props: {
    plan: {
      type: Object,
      default: null,
    },
  },
  computed: {
    items() {
      const { cores, ram, disk } = this.plan;
      return [
        { label: "Core", icon: "database", value: cores },
        { label: "RAM", icon: "memory", value: `${(ram / 1024).toFixed(1)} GB` },
        { label: "Disk", icon: "sd_card", value: `${disk || "-"} GB` },
      ];
    },
  },
};
</script>
