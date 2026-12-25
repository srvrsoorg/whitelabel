<template>
  <div>
    <TableSkeleton :head="head" media="Name" margin="mt-0" class="hidden xl:block" />
    <ul class="grid gap-4 md:grid-cols-2 xl:hidden">
      <li v-for="n in 4" :key="n" class="panel p-4">
        <div class="flex items-center gap-3">
          <Skeleton class="h-9 w-9 flex-shrink-0" />
          <div class="min-w-0 flex-1 space-y-2">
            <Skeleton class="h-4 w-32" />
            <Skeleton class="h-3 w-24" />
          </div>
          <Skeleton class="h-5 w-20" />
        </div>
        <div class="my-4 space-y-3.5 border-t border-line pt-4">
          <div v-for="row in 5" :key="row" class="flex justify-between gap-4">
            <Skeleton class="w-20" />
            <Skeleton class="w-28" />
          </div>
        </div>
        <Skeleton class="h-9 w-full" />
      </li>
    </ul>
  </div>
</template>

<script>
export default {
  name: "ServerListSkeleton",
  props: { head: { type: Array, required: true } },
};
</script>
