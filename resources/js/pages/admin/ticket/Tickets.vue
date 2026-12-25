<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="sm:flex justify-between items-center gap-5">
    <h1 class="text-2xl font-semibold tracking-tight text-foreground flex items-center">
      Tickets
    </h1>
    <div class="flex gap-5 items-center mt-4 sm:mt-0">
      <SearchInput v-model="search" placeholder="Search" class="w-full sm:w-72" @search="handleSearch()" @clear="clearSearch" />
      <div class="flex items-center gap-5 sm:mt-0">
        <div>
          <RefreshButton :loading="refreshing" @click="fetchTicket(pagination.current_page)" />
        </div>
      </div>
    </div>
  </div>
  <div class="border-b border-line my-4">
    <nav class="flex sm:gap-8" aria-label="Tabs">
      <div class="border-line text-sm flex sm:space-x-7 xs:space-x-5 space-x-2">
        <button
          @click="changeStatus(tab)"
          v-for="tab in tabs"
          :key="tab"
          :class="[
            tab.status === status
              ? 'border-b-2 text-brand-text border-brand'
              : '',
            'whitespace-nowrap text-sm flex gap-2 px-1.5 py-2 font-medium',
          ]"
        >
          <span>{{ tab.name }}</span>
          <span
            :class="[
              tab.status === status
                ? 'bg-brand text-brand-fg'
                : 'bg-muted text-muted-fg',
              'rounded-full px-2.5 py-[1px]  text-[12px] flex  items-center',
            ]"
            >{{ tab.count }}</span
          >
        </button>
      </div>
    </nav>
  </div>
  <div class="my-5">
    <Table :head="thead" v-if="ticketData.length > 0">
      <tr
        v-for="ticket in ticketData"
        :key="ticket"
        class="border-b border-line text-foreground"
      >
        <td class="whitespace-nowrap text-left py-3 px-4 text-sm pl-5">
          #{{ ticket.id }}
        </td>
        <td
          class="whitespace-nowrap py-3 px-4 text-sm truncate max-w-[300px] flex items-center"
        >
          <span v-tooltip="ticket.title" class="truncate pt-1">
            {{ ticket.title }}
          </span>
        </td>
        <td
          class="whitespace-nowrap text-left py-3 px-4 text-sm max-w-44 truncate capitalize"
        >
          <span
            class="capitalize"
            v-tooltip="capitalizedDepartment(ticket.department)"
          >
            {{ ticket.department }}
          </span>
        </td>

        <td class="whitespace-nowrap text-left max-w-44 truncate py-3 px-4 text-sm">
         <span v-tooltip="ticket?.latest_reply ? `${ticket.latest_reply.created_at_human} by ${ticket.latest_reply.reply_by}` : '-'">
           {{
            ticket?.latest_reply
              ? `${ticket.latest_reply.created_at_human} by ${ticket.latest_reply.reply_by}`
              : "-"
          }}
         </span>
        </td>
        <td class="whitespace-nowrap text-left py-3 px-4 text-sm">
          {{ ticket.formatted_created_at }}
        </td>
        <td class="whitespace-nowrap text-center py-3 px-4 text-sm">
          <div class="flex items-center gap-2">
            <router-link
              aria-label="View" :to="{ name: 'adminTicketShow', params: { id: ticket.id } }"
              v-tooltip="'View'" class="btn-row w-8">
              <span
                class="inline-flex"
              ><Icon name="visibility" :size="20" /></span>
            </router-link>

            <button
              @click="openModal(ticket.id, 'closed')" v-tooltip="'Close Ticket'" v-if="ticket.status === 'open'" class="btn-row w-8 btn-row-danger"><Icon name="cancel" /></button>

            <button
              @click="openModal(ticket.id, 'open')" v-tooltip="'Open Ticket'" v-if="ticket.status === 'closed'" class="btn-row w-8"><Icon name="cached" /></button>
          </div>
        </td>
      </tr>
      <template #pagination>
        <div
          v-if="pagination.total > 10"
          :class="[
            pagination.total > 10 ? 'justify-between' : 'justify-end',
            'sm:flex gap-3  py-5 px-4',
          ]"
        >
          <div v-if="pagination.total > 10">
            <Perpage v-model="per_page" :initialPerPage="pagination.per_page" @change="handlePerPageChange" />
          </div>
          <div v-if="ticketData.length > 0" class="mt-5 sm:mt-0">
            <Pagination
              :pagination="pagination"
              @page-change="handlePageChange"
            />
          </div>
        </div>
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :heads="6" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="6" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? "Please wait..." : "No Tickets Found" }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
  <Confirmation
    :show="openConfirmation"
    @closeModal="closeModal"
    :showLoader="showLoader"
    :confirmationTitle="
      ticketStatus == 'closed' ? 'Close Ticket' : 'Open Ticket'
    "
    :submitBtnTitle="`Yes I'm Sure`"
    @confirm="updateTicketStatus"
  >
    <template #icon>
      <span class="inline-flex text-danger"
        ><Icon name="confirmation_number" :size="18" /></span>
    </template>
    <template #content>
      <p class="text-sm text-muted-fg">
        Would you like to
        {{ ticketStatus == "closed" ? "close" : "open" }} the ticket?
      </p>
      <p class="my-5 text-sm font-medium" v-if="ticketStatus === 'closed'">
        Once closed, the ticket will be marked as resolved.
      </p>
    </template>
  </Confirmation>
</template>
  <script>
export default {
  name: "Ticket",
  data: {
    breadcrumb: {
      title: "Tickets",
      icon: "confirmation_number",
      pages: [
        {
            name: "Tickets"
        }
        ],
    },
    status: "open",
    search: "",
    tabs: [
      { name: "Open Tickets", current: true, status: "open", count: 0 },
      { name: "Closed Tickets", current: false, status: "closed", count: 0 },
    ],
    thead: [
      { title: "ID", classes: "pl-5" },
      { title: "Title" },
      { title: "Department" },
      { title: "Last Response", classes: "whitespace-nowrap" },
      { title: "Created At", classes: "whitespace-nowrap" },
      { title: "Actions", classes: "text-end" },
    ],
    ticketData: [],
    pagination: {
      current_page: 1,
      last_page: 1,
      per_page: 10,
      total: 0,
      next_page_url: null,
      prev_page_url: null,
    },
    refreshing: false,
    per_page: 10,
    open: false,
    department: [
      { name: "Account", value: "account" },
      { name: "Billing", value: "billing" },
      { name: "Technical", value: "technical" },
      { name: "Bug", value: "bug" },
    ],
    serverData: [],
    processing: false,
    openConfirmation: false,
    showLoader: false,
    ticketId: null,
    ticketStatus: null,
  },
  computed: {
    capitalizedDepartment() {
      return (department) => {
        return department.charAt(0).toUpperCase() + department.slice(1);
      };
    },
  },
  methods: {
    changeStatus(tab) {
      this.status = tab.status;
      this.per_page = 10;
      this.fetchTicket();
    },

    async fetchTicket(page = "") {
      this.refreshing = true;
      let url = `/admin/tickets?page=${page}&per_page=${this.per_page}&status=${this.status}&search=${this.search}`;
      await this.$axios
        .get(url)
        .then(({ data }) => {
          this.tabs = this.tabs.map((tab) => {
            if (tab.status === "open") {
              return { ...tab, count: data.open_tickets_count };
            }
            if (tab.status === "closed") {
              return { ...tab, count: data.closed_tickets_count };
            }
            return tab;
          });

          this.ticketData = data.tickets.data;
          this.pagination = {
            current_page: data.tickets.current_page,
            last_page: data.tickets.last_page,
            per_page: data.tickets.per_page,
            total: data.tickets.total,
            next_page_url: data.tickets.next_page_url,
            prev_page_url: data.tickets.prev_page_url,
          };
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
        });
    },
    handlePerPageChange() {
      this.fetchTicket(1);
    },
    handlePageChange(newPage) {
      this.fetchTicket(newPage);
    },
    openModal(ticketId, status) {
      this.openConfirmation = true;
      this.ticketId = ticketId;
      this.ticketStatus = status;
    },
    closeModal() {
      this.openConfirmation = false;
      this.showLoader = false;
      this.ticketId = null;
      this.ticketStatus = null;
    },
    removeAttachment() {
      this.attachment = null;
      this.fileURL = null;
      this.fileName = "";
      this.ticket.attachment = null;
    },
    async updateTicketStatus() {
      this.showLoader = true;
      await this.$axios
        .patch(`/admin/tickets/${this.ticketId}/${this.ticketStatus}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchTicket();
          this.closeModal();
        })
        .catch(({ response }) => {
          this.closeModal();
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
    clearSearch() {
      this.search = "";
      this.handleSearch();
    },
  },
  mounted() {
    this.handleSearch = this.$debounce(this.fetchTicket, 1000);
    this.fetchTicket();
  },
};
</script>
