<template>
  <div
    v-if="pagination.total > SIZES[0]"
    class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 text-sm text-muted-fg"
  >
    <span role="status">{{ $t("Showing {first}–{last} of {total}", { first, last, total: pagination.total }) }}</span>
    <div class="contents flex-wrap items-center gap-x-6 gap-y-3 sm:flex">
      <label class="flex items-center gap-2">
        {{ $t("Rows per page") }}
        <select class="field !w-20" :value="perPage" :disabled="busy" @change="changeSize(Number($event.target.value))">
          <option v-for="size in SIZES" :key="size" :value="size">{{ size }}</option>
        </select>
      </label>
      <!-- Phones show fewer page numbers, so the buttons stay on one line. -->
      <nav
        v-for="view in pages > 1 ? VIEWS : []"
        :key="view.near"
        :class="['items-center gap-1', view.classes]"
        :aria-label="$t('Pagination')"
      >
        <button
          type="button"
          class="btn btn-neutral btn-icon"
          :aria-label="$t('Previous page')"
          :disabled="busy || page <= 1"
          @click="goTo(page - 1)"
        >
          <Icon name="chevron-left" />
        </button>
        <template v-for="item in items(view.near)" :key="item">
          <span v-if="typeof item === 'string'" class="flex h-9 w-6 items-center justify-center sm:w-9" aria-hidden="true">…</span>
          <button
            v-else
            type="button"
            :class="['btn min-w-9 !px-2 tabular-nums', item === page ? 'btn-brand pointer-events-none' : 'btn-neutral']"
            :aria-label="$t('Page {number}', { number: item })"
            :aria-current="item === page ? 'page' : null"
            :disabled="busy && item !== page"
            @click="goTo(item)"
          >
            {{ item }}
          </button>
        </template>
        <button
          type="button"
          class="btn btn-neutral btn-icon"
          :aria-label="$t('Next page')"
          :disabled="busy || page >= pages"
          @click="goTo(page + 1)"
        >
          <Icon name="chevron-right" />
        </button>
      </nav>
    </div>
  </div>
</template>

<script>
const SIZES = [10, 20, 50, 100];
const VIEWS = [
  { near: 1, classes: "hidden sm:flex" },
  { near: 0, classes: "flex w-full justify-center sm:hidden" },
];

export default {
  name: "Pagination",
  props: {
    pagination: { type: Object, required: true },
    perPage: { type: [Number, String], default: SIZES[0] },
    busy: Boolean,
  },
  emits: ["update:perPage", "page-change", "per-page-change"],
  data() {
    return { SIZES, VIEWS };
  },
  computed: {
    page() {
      return this.pagination.current_page;
    },
    pages() {
      return this.pagination.last_page;
    },
    first() {
      return (this.page - 1) * this.pagination.per_page + 1;
    },
    last() {
      return Math.min(this.page * this.pagination.per_page, this.pagination.total);
    },
  },
  methods: {
    items(near) {
      const { page, pages } = this;
      const shown = new Set([1, pages]);
      for (let n = page - near; n <= page + near; n++) shown.add(n);
      if (near && page <= 3) [2, 3, 4].forEach((n) => shown.add(n));
      if (near && page >= pages - 2) [pages - 3, pages - 2, pages - 1].forEach((n) => shown.add(n));
      const sorted = [...shown].filter((n) => n >= 1 && n <= pages).sort((a, b) => a - b);
      return sorted.flatMap((n, i) => (i && n - sorted[i - 1] > 1 ? [`gap-${n}`, n] : [n]));
    },
    goTo(page) {
      this.$emit("page-change", page);
      this.showListTop();
    },
    changeSize(size) {
      this.$emit("update:perPage", size);
      this.$emit("per-page-change", size);
      this.showListTop();
    },
    showListTop() {
      const list = this.$el.closest("[data-list]");
      if (list?.getBoundingClientRect().top < 64) list.scrollIntoView();
    },
  },
};
</script>
