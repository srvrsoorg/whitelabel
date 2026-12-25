<template>
  <Badge :badgeTitle="look.title" :variant="look.variant" />
</template>

<script>
const LOOKS = {
  0: { title: "Failed", variant: "danger" },
  1: { title: "Success", variant: "success" },
  2: { title: "Pending", variant: "warning" },
  3: { title: "Refunded", variant: "dark" },
};

export default {
  name: "TransactionStatus",
  props: { status: { type: [Number, String], default: null } },
  computed: {
    look() {
      return LOOKS[this.status] ?? { title: "-", variant: "dark" };
    },
  },
};
</script>
