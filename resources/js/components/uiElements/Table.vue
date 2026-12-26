<template>
  <div :class="['scroll-mt-20', ...customClass, margin || 'mt-5']" data-list>
    <div :class="mode === 'cards' ? 'table-cards' : ['panel overflow-hidden', { 'table-compact': mode === 'compact' }]">
      <div ref="box" :class="['custom-scrollbar overflow-x-auto', bodyHeight]">
        <table ref="table" class="min-w-full text-sm">
          <thead v-if="head.length" class="sticky top-0 z-10 whitespace-nowrap bg-card-head">
            <tr class="border-b border-line">
              <th
                v-for="(header, index) in head"
                :key="index"
                scope="col"
                :class="['h-11 px-4 text-left align-middle font-medium text-muted-fg', header?.classes]"
              >
                <slot name="head" :title="header.title ?? header">{{ $label(header.title ?? header) }}</slot>
              </th>
            </tr>
          </thead>
          <tbody :class="['divide-y divide-line transition-opacity', { 'opacity-50': busy }]" :aria-busy="busy">
            <slot />
          </tbody>
        </table>
      </div>
      <div v-if="$slots.pagination" class="table-footer"><slot name="pagination" /></div>
    </div>
  </div>
</template>

<script>
export default {
  props: {
    customClass: {
      type: Array,
      default: () => []
    },
    head: {
      type: Array,
      default: () => []
    },
    margin: {
      type: String
    },
    bodyHeight: {
      type: String
    },
    busy: Boolean
  },
  data() {
    return { mode: "full" };
  },
  mounted() {
    this.labelCells();
    this.observer = new ResizeObserver(() => this.fit());
    this.observer.observe(this.$refs.box);
    this.observer.observe(this.$refs.table);
  },
  updated() {
    this.labelCells();
    this.fit();
  },
  beforeUnmount() {
    this.observer.disconnect();
  },
  methods: {
    // Nothing may hide to the right: a wide screen gets tighter columns first, then rows become cards.
    fit() {
      const { table } = this.$refs;
      // Measured outside the panel: its border is missing in cards mode, and a different width there would switch forever.
      const space = this.$el.clientWidth - 2;
      if (space <= 0) return;
      if (this.mode === "cards") {
        const wideNow = space >= 900 && this.cardsAt < 900;
        if (space >= this.cardsBelow || wideNow) this.mode = "full";
      } else if (table.offsetWidth > space + 1) {
        if (this.mode === "full" && space >= 900) {
          this.compactBelow = table.offsetWidth;
          this.mode = "compact";
        } else {
          this.cardsBelow = table.offsetWidth;
          this.cardsAt = space;
          this.mode = "cards";
        }
      } else if (this.mode === "compact" && space >= this.compactBelow) {
        this.mode = "full";
      }
    },
    labelCells() {
      const titles = this.head.map((header) => header?.title ?? header ?? "");
      for (const row of this.$refs.table.tBodies[0].rows) {
        for (const cell of row.cells) {
          const title = cell.colSpan > 1 ? "" : titles[cell.cellIndex];
          cell.dataset.label = !title || title === "Actions" ? "" : this.$label(title);
        }
      }
    },
  },
}
</script>
