<template>
  <router-link
    :to="to"
    class="inline-flex max-w-full items-center print:hidden gap-1.5 rounded-sm text-sm font-medium text-brand-text outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand"
  >
    <Icon name="back" />
    <span class="min-w-0"><slot /></span>
  </router-link>
</template>

<script>
export default {
  props: { to: { type: [String, Object], required: true } },
};
</script>
