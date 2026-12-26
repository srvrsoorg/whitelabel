<template>
  <div role="status" :aria-label="$t('Loading messages')" class="space-y-6">
    <div v-for="n in 4" :key="n" :class="['flex gap-3', { 'flex-row-reverse': n % 2 === 0 }]">
      <Skeleton class="h-9 w-9 flex-shrink-0 !rounded-full" />
      <div :class="['flex w-3/5 flex-col gap-2', { 'items-end': n % 2 === 0 }]">
        <Skeleton class="w-32" />
        <Skeleton :class="['w-full', n % 2 ? 'h-16' : 'h-10']" />
      </div>
    </div>
  </div>
</template>

<script>
export default { name: "TicketSkeleton" };
</script>
