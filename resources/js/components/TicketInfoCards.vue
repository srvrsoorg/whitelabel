<template>
  <div class="space-y-4">
    <section v-for="card in cards" :key="card.title" class="panel">
      <div class="panel-head !px-4 !py-3">
        <Icon :name="card.icon" :size="18" class="text-brand-text" />
        <h2 class="flex-1 text-sm font-semibold">{{ card.title }}</h2>
        <ServerStatus v-if="card.status" :value="card.status" />
      </div>
      <dl class="space-y-2.5 p-4 text-sm">
        <div v-for="row in card.rows" :key="row.label" class="flex justify-between gap-4">
          <dt class="text-muted-fg">{{ row.label }}</dt>
          <dd :class="['min-w-0 truncate', { capitalize: row.capital }]" v-tooltip="row.value">{{ row.value || "-" }}</dd>
        </div>
      </dl>
    </section>
  </div>
</template>

<script>
import ServerStatus from "@/components/user/servers/ServerStatus.vue";

export default {
  name: "TicketInfoCards",
  components: { ServerStatus },
  props: { cards: { type: Array, required: true } },
};
</script>
