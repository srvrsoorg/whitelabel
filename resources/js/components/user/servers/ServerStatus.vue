<template>
  <span :class="['inline-flex items-center gap-1.5 whitespace-nowrap rounded-sm px-[7px] py-0.5 text-xs font-medium', status.color]">
    <span class="h-1.5 w-1.5 flex-shrink-0 bg-current" aria-hidden="true"></span>
    <span class="inline-block first-letter:uppercase">{{ $label(status.label) }}</span>
  </span>
</template>

<script>
export default {
  name: "ServerStatus",
  props: {
    value: {
      type: String,
      default: "",
    },
  },
  computed: {
    status() {
      switch (this.value) {
        case "1":
          return { label: "Connected", color: "bg-success/10 text-success" };
        case "0":
          return { label: "Disconnected", color: "bg-danger/10 text-danger" };
        case "failed":
          return { label: "Failed", color: "bg-danger/10 text-danger" };
        default:
          return { label: this.value.charAt(0).toUpperCase() + this.value.slice(1) || "-", color: "bg-muted text-muted-fg" };
      }
    },
  },
};
</script>
