<template>
  <section class="panel card-list">
    <div class="panel-head">
      <span class="icon-tile"><Icon name="confirmation_number" :size="18" /></span>
      <h2 class="min-w-0 flex-1 text-[15px] font-semibold tracking-tight">{{ $t("Tickets") }}</h2>
      <RefreshButton :loading="refreshing" @click="fetchTickets(tickets?.current_page)" />
    </div>
    <Table v-if="tickets?.data.length" :head="thead" :busy="refreshing">
      <tr
        v-for="ticket in tickets.data"
        :key="ticket.id"
        class="cursor-pointer hover:bg-muted/50"
        @click="$router.push(page(ticket))"
      >
        <td class="whitespace-nowrap px-4 py-3 pl-5">#{{ ticket.id }}</td>
        <td class="max-w-[300px] px-4 py-3">
          <router-link
            :to="page(ticket)"
            v-tooltip="ticket.title"
            class="block truncate rounded-sm font-medium outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand"
            @click.stop
          >
            {{ ticket.title }}
          </router-link>
        </td>
        <td class="whitespace-nowrap px-4 py-3">{{ department(ticket) }}</td>
        <td class="whitespace-nowrap px-4 py-3">{{ formatDate(ticket.last_reply_at) }}</td>
        <td class="whitespace-nowrap px-4 py-3">
          <Badge v-if="ticket.status === 'open'" badgeTitle="Open" variant="success" />
          <Badge v-else badgeTitle="Closed" variant="dark" />
        </td>
        <td class="whitespace-nowrap py-3 pl-2 pr-5">
          <div class="flex justify-end">
            <router-link :to="page(ticket)" :aria-label="$t('View')" v-tooltip="$t('View')" class="btn-row w-8" @click.stop>
              <Icon name="view" :size="20" />
            </router-link>
          </div>
        </td>
      </tr>
      <template #pagination>
        <Pagination
          v-model:perPage="perPage"
          :pagination="tickets"
          :busy="refreshing"
          @page-change="fetchTickets"
          @per-page-change="fetchTickets(1)"
        />
      </template>
    </Table>
    <TableSkeleton v-else-if="refreshing" :head="thead" :rows="3" />
    <p v-else class="px-5 py-8 text-center text-sm text-muted-fg">{{ error || $t("No Tickets Found") }}</p>
  </section>
</template>

<script>
export default {
  name: "AdminServerTickets",
  data() {
    return {
      tickets: null,
      perPage: 10,
      refreshing: false,
      error: "",
      thead: [
        { title: "ID", classes: "pl-5" },
        { title: "Title" },
        { title: "Department" },
        { title: "Last Response" },
        { title: "Status" },
        { title: "Actions", classes: "pl-2 pr-5 text-right" },
      ],
    };
  },
  created() {
    this.fetchTickets();
  },
  methods: {
    page({ id }) {
      return { name: "adminTicketShow", params: { id } };
    },
    department({ department }) {
      return department ? this.$label(department.charAt(0).toUpperCase() + department.slice(1)) : "-";
    },
    async fetchTickets(page = 1) {
      this.refreshing = true;
      try {
        const { data } = await this.$axios.get(
          `/admin/servers/${this.$route.params.server}/tickets?page=${page}&per_page=${this.perPage}`,
        );
        this.tickets = data.tickets;
      } catch ({ response }) {
        this.error = response.data.message;
        if (this.tickets) this.$toast.error(this.error);
      } finally {
        this.refreshing = false;
      }
    },
  },
};
</script>
