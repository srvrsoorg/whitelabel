<template>
  <div :class="[...customClass, margin || 'mt-5']">
    <div class="panel overflow-hidden">
      <div :class="['custom-scrollbar overflow-x-auto', bodyHeight]">
        <table class="min-w-full text-sm">
          <thead v-if="head.length" class="sticky top-0 z-10 whitespace-nowrap bg-card-head">
            <tr class="border-b border-line">
              <th
                v-for="(header, index) in head"
                :key="index"
                scope="col"
                :class="['h-11 px-4 text-left align-middle font-medium text-muted-fg', header?.classes]"
              >
                <Skeleton v-if="header === null" :count="1" />
                <template v-else>{{ header.title ?? header }}</template>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <slot />
          </tbody>
        </table>
      </div>
    </div>
    <slot name="pagination"></slot>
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
    }
  }
}
</script>
