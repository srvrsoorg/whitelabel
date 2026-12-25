<template>
  <Badge :badgeTitle="look.title" :variant="look.variant" class="flex-shrink-0" />
</template>

<script>
const LOOKS = {
  active: { title: "Active", variant: "success" },
  pending: { title: "Pending", variant: "dark" },
  banned: { title: "Banned", variant: "danger" },
};

export default {
  name: "UserStatus",
  props: { status: { type: String, default: "" } },
  computed: {
    look() {
      return LOOKS[this.status] ?? { title: this.status || "-", variant: "dark" };
    },
  },
};
</script>
