
<template>
  <TailwindPagination
    class="flex flex-wrap"
    :active-classes="[
      '!bg-brand/10 !border-line !px-3 !py-2 !text-sm !text-brand-text font-medium',
    ]"
    :item-classes="[
      '!bg-card !text-muted-fg !text-sm !border-line hover:!bg-muted first:rounded-l-lg last:rounded-r-lg !px-3 !py-2',
    ]"
    :limit="1"
    :data="pagination"
    @pagination-change-page="changePage"
  >
    <template #prev-nav>
      <div class="flex items-center gap-2">
        <Icon name="chevron-left" />
        <span>Previous</span>
      </div>
    </template>
    <template #next-nav>
      <div class="flex items-center gap-2">
        <span>Next</span>
        <Icon name="chevron-right" />
      </div>
    </template>
  </TailwindPagination>
</template>

<script>
import { TailwindPagination } from "laravel-vue-pagination";

export default {
  props: ["pagination"],
  components: { TailwindPagination },
  methods: {
    changePage(value) {
      this.$emit("page-change", value);
    },
  },
};
</script>
