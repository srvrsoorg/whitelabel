<template>
  <span :class="['inline-flex h-fit items-center gap-1 rounded-sm px-[7px] py-0.5 text-xs font-medium tabular-nums', look.color]">
    {{ value }}%
    <Icon v-if="look.icon" :name="look.icon" :size="12" />
  </span>
</template>

<script>
export default {
  name: "Trend",
  props: { value: { type: [Number, String], default: 0 } },
  computed: {
    look() {
      const value = Number(this.value);
      if (value > 0) return { color: "bg-success/10 text-success", icon: "arrow_upward" };
      if (value < 0) return { color: "bg-danger/10 text-danger", icon: "arrow_downward" };
      return { color: "bg-muted text-muted-fg", icon: null };
    },
  },
};
</script>
