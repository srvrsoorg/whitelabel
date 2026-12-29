<template>
  <div class="panel-head">
    <span class="icon-tile max-[359px]:hidden"><Icon :name="icon" :size="18" /></span>
    <h2 class="min-w-0 flex-1 text-[15px] font-semibold tracking-tight">{{ title }}</h2>
    <router-link
      :to="{ name: page }"
      class="flex-shrink-0 rounded-sm text-sm font-medium text-brand-text outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand"
    >
      {{ $t("View all") }}
    </router-link>
  </div>
</template>

<script>
export default {
  name: "CardHead",
  props: {
    icon: { type: String, required: true },
    title: { type: String, required: true },
    page: { type: String, required: true },
  },
};
</script>
