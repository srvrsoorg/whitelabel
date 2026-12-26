<template>
  <div v-if="plan" class="flex flex-wrap items-center justify-end gap-x-3 whitespace-nowrap xl:flex-nowrap xl:justify-start">
    <div
      v-for="item in items"
      :key="item.label"
      class="flex items-center gap-1.5"
      v-tooltip="$t(item.label)"
    >
      <Icon :name="item.icon" :size="14" class="text-muted-fg" />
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
        { label: "Core", icon: "cpu", value: cores },
        { label: "RAM", icon: "memory", value: `${(ram / 1024).toFixed(1)} GB` },
        { label: "Disk", icon: "disk", value: `${disk || "-"} GB` },
      ];
    },
  },
};
</script>
