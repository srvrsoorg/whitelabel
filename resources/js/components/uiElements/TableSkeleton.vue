<template>
  <Table :head="head">
    <tr v-for="row in rows" :key="row">
      <td v-for="(column, index) in columns" :key="index" :class="['px-4 py-3', column.classes]">
        <div v-if="column.kind === 'actions'" :class="['flex gap-2', column.align]">
          <Skeleton v-for="n in 2" :key="n" class="h-8 w-8" />
        </div>
        <div v-else-if="column.kind === 'media'" class="flex items-center gap-3">
          <Skeleton class="h-8 w-8 flex-shrink-0" />
          <div class="space-y-2">
            <Skeleton class="h-4 w-32" />
            <Skeleton class="h-3 w-24" />
          </div>
        </div>
        <div v-else :class="['flex', column.align]">
          <Skeleton :class="column.size" />
        </div>
      </td>
    </tr>
  </Table>
</template>

<script>
const SIZES = ["h-4 w-24", "h-4 w-16", "h-4 w-28", "h-4 w-20"];

export default {
  name: "TableSkeleton",
  props: {
    head: { type: Array, required: true },
    // The title of the column with a logo or picture.
    media: { type: String, default: null },
    rows: { type: Number, default: 6 },
  },
  computed: {
    columns() {
      return this.head.map((header, index) => {
        const title = header.title ?? header;
        const classes = String(header.classes ?? "");
        const align = classes.includes("text-center")
          ? "justify-center"
          : classes.includes("text-right") ? "justify-end" : "";
        const kind = title === this.media ? "media" : /^actions?$/i.test(title) && index === this.head.length - 1 ? "actions" : "text";
        const size = /status|verified|active|visible/i.test(title)
          ? "h-5 w-16"
          : /^(id|#)$/i.test(title) ? "h-4 w-8" : SIZES[index % SIZES.length];
        return {
          kind,
          size,
          align,
          classes: [kind === "media" && "card-title", classes.match(/\S*(hidden|table-cell|pl-5|pr-5)/g)],
        };
      });
    },
  },
};
</script>
