<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <h1 class="text-2xl font-semibold tracking-tight text-foreground flex items-center">
      {{ $t("Tickets") }}
    </h1>
    <div class="flex w-full items-center gap-2 sm:w-auto">
      <SearchInput v-model="search" :placeholder="$t('Search')" class="flex-1 sm:w-72" @search="handleSearch()" @clear="clearSearch" />
      <RefreshButton :loading="refreshing" @click="fetchTicket(pagination.current_page)" />
      <Button @click="openModal"><Icon name="plus" /> {{ $t("Create") }}</Button>
    </div>
  </div>
  <div class="border-b border-line my-4">
    <nav class="flex gap-8" :aria-label="$t('Tabs')">
      <div class="flex gap-2 text-sm max-xs:w-full xs:gap-5 sm:gap-7">
        <button
          @click="changeStatus(tab)"
          v-for="tab in tabs"
          :key="tab"
          :class="[
            tab.status === status
              ? 'border-b-2 text-brand-text border-brand'
              : '',
            'flex items-center justify-center gap-1.5 px-1 py-2 text-sm font-medium max-xs:flex-auto xs:gap-2 xs:whitespace-nowrap xs:px-1.5',
          ]"
        >
          <span>{{ $label(tab.name) }}</span>
          <span
            :class="[
              tab.status === status
                ? 'bg-brand text-brand-fg'
                : 'bg-muted text-muted-fg',
              'flex items-center rounded-full px-2 py-px text-[12px] xs:px-2.5',
            ]"
            >{{ tab.count }}</span
          >
        </button>
      </div>
    </nav>
  </div>
  <div class="my-5">
    <Table :head="thead" v-if="ticketData.length > 0" :busy="refreshing">
      <tr
        v-for="ticket in ticketData"
        :key="ticket"
        class="border-b border-line text-foreground"
      >
        <td class="whitespace-nowrap text-left py-3 px-4 text-sm pl-5">
          #{{ ticket.id }}
        </td>
        <td
          class="whitespace-nowrap py-3 px-4 text-sm max-w-[300px] truncate"
        >
          <span class="truncate" v-tooltip="ticket.title">
            {{ ticket.title }}
          </span>
        </td>
        <td
          class="whitespace-nowrap text-left py-3 px-4 text-sm max-w-44 truncate"
        >
          <span
            v-tooltip="capitalizedDepartment(ticket.department)"
          >
            {{ capitalizedDepartment(ticket.department) }}
          </span>
        </td>
        <td
          class="whitespace-nowrap text-left max-w-44 truncate py-3 px-4 text-sm"
        >
         <span v-tooltip="ticket?.latest_reply ? $t('{time} by {name}', { time: ticket.latest_reply.created_at_human, name: ticket.latest_reply.reply_by }) : '-'">
           {{
            ticket?.latest_reply
              ? $t("{time} by {name}", { time: ticket.latest_reply.created_at_human, name: ticket.latest_reply.reply_by }) : "-"
          }}
         </span>
        </td>
        <td class="whitespace-nowrap text-left py-3 px-4 text-sm">
          {{ ticket.formatted_created_at }}
        </td>
        <td class="whitespace-nowrap py-3 pl-2 pr-5">
          <div class="flex items-center justify-end gap-2">
            <router-link
              :aria-label="$t('View')" :to="{ name: 'ticketshow', params: { id: ticket.id } }" class="btn-row w-8">
              <span
                class="inline-flex"
                v-tooltip="$t('View')"
              ><Icon name="visibility" :size="20" /></span>
            </router-link>
            <button
              @click="openConfirmationModal(ticket.id, 'closed')" v-tooltip="$t('Close Ticket')" v-if="ticket.status === 'open'" class="btn-row w-8 btn-row-danger"><Icon name="cancel" /></button>

            <button
              @click="openConfirmationModal(ticket.id, 'open')" v-tooltip="$t('Open Ticket')" v-if="ticket.status === 'closed'" class="btn-row w-8"><Icon name="cached" /></button>
          </div>
        </td>
      </tr>
      <template #pagination>
        <Pagination
          v-model:perPage="per_page"
          :pagination="pagination"
          :busy="refreshing"
          @page-change="handlePageChange"
          @per-page-change="handlePerPageChange"
        />
      </template>
    </Table>
    <template v-else>
      <TableSkeleton :head="thead" v-if="refreshing" />
      <Table :head="thead" v-else>
        <tr>
          <td colspan="6" class="px-6 py-8 text-center text-muted-fg">
            {{ refreshing ? $t("Please wait...") : $t("No Tickets Found") }}
          </td>
        </tr>
      </Table>
    </template>
  </div>
  <Modal
    :customClass="['md:max-w-3xl']"
    :modelIcon="'confirmation_number'"
    :modalTitle="$t('Create Ticket')"
    :openModal="open"
    @closeModal="closeModal"
  >
    <div class="grid md:grid-cols-3 grid-cols-1 sm:gap-5 gap-3 mb-5">
      <div>
        <label
          class="font-medium text-sm required"
          >{{ $t("Title") }}</label
        >
        <div class="mt-2">
          <input
            v-model="ticket.title"
            type="text"
            id="title"
            :placeholder="$t('Enter Title')"
            class="field"
          />
        </div>
        <small
          id="title_message"
          class="text-danger error_message text-xs"
        ></small>
      </div>
      <div>
        <label
          class="font-medium text-sm required"
          >{{ $t("Department") }}</label
        >
        <select
          v-model="ticket.department"
          id="department"
          class="field mt-2"
        >
          <option value="" disabled>{{ $t("Select a Department") }}</option>
          <option
            v-for="department in department"
            :key="department"
            :value="department.value"
          >
            {{ $t(department.name) }}
          </option>
        </select>
        <small
          id="department_message"
          class="text-danger error_message text-xs"
        ></small>
      </div>
      <div>
        <label class="font-medium text-sm">{{ $t("Server (optional)") }}</label>
        <select
          v-model="ticket.server_id"
          id="server_id"
          class="field mt-2"
        >
          <option value="">{{ $t("Select a server") }}</option>
          <option
            v-for="server in serverData"
            :key="server.id"
            :value="server.id"
            v-tooltip="`${server.name} (${server.ip})`"
          >
            {{ truncateServerName(server.name) }} ({{
              truncateServerIP(server.ip)
            }})
          </option>
        </select>
        <small
          id="server_id_message"
          class="text-danger error_message text-xs"
        ></small>
      </div>
    </div>
    <div class="my-5">
      <label
        class="font-medium text-sm required"
        >{{ $t("Description") }}</label
      >
      <textarea
        v-model="ticket.description"
        id="description"
        cols="30"
        rows="6"
        :placeholder="$t('Describe your question or problem')"
        class="field !h-auto py-2 mt-2"
      ></textarea>
      <small
        id="description_message"
        class="text-danger error_message text-xs"
      ></small>
    </div>
    <p v-if="error" role="alert" class="mt-4 rounded-md border border-danger/25 bg-danger/5 px-3 py-2 text-sm text-danger">{{ error }}</p>
    <div class="panel-foot justify-between">
      <div class="min-w-0">
        <div class="relative flex w-fit cursor-pointer">
          <input
            @change="handleFileUpload"
            type="file"
            id="attachment"
            accept=".jpeg,.jpg,.png,.webp"
            class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
          />
          <button
            class="flex h-9 cursor-pointer items-center gap-1.5 text-sm font-medium text-brand-text"
          >
            <span class="inline-flex"><Icon name="upload" :size="18" /></span>
            <span class="whitespace-nowrap">{{ $t("Add Attachment") }}</span>
          </button>
        </div>
        <div v-if="fileURL" class="flex items-center gap-1.5 text-sm">
          <p class="min-w-0 truncate" v-tooltip="fileName">{{ $t("Selected file: {name}", { name: fileName }) }}</p>
          <button
            type="button"
            :aria-label="$t('Remove')"
            v-tooltip="$t('Remove')"
            class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-sm text-danger hover:bg-danger/10"
            @click="removeAttachment"
          >
            <Icon name="close" :size="14" />
          </button>
        </div>
        <small
          id="attachment_message"
          class="text-danger error_message text-xs block"
        ></small>
      </div>
      <div class="ml-auto flex items-center gap-2">
      <button @click="closeModal" type="button" class="btn btn-neutral">
        {{ $t("Cancel") }}
      </button>
      <Button :disabled="processing" @click="createTicket">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Create") }}
      </Button>
      </div>
    </div>
  </Modal>
  <Confirmation
    :show="openConfirmation"
    @closeModal="closeModal"
    :showLoader="showLoader"
    :confirmationTitle="
      ticketStatus == 'closed' ? $t('Close Ticket') : $t('Open Ticket')
    "
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="updateTicketStatus"
  >
    <template #icon>
      <span class="inline-flex text-danger"
        ><Icon name="confirmation_number" :size="18" /></span>
    </template>
    <template #content>
      <p v-if="ticketStatus != 'closed'" class="text-sm text-muted-fg">
        {{ $t("Would you like to open your ticket?") }}
      </p>
      <div class="mb-5" v-if="ticketStatus == 'closed'">
        <p class="text-sm font-medium">
          {{ $t("If your question is answered, you can close the ticket. You can open it again later.") }}
        </p>
      </div>
    </template>
  </Confirmation>
</template>
<script>
export default {
  name: "Ticket",
  data: {
    breadcrumb: {
      icon: "confirmation_number",
      pages: [{ name: "Tickets" }],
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
      { title: "Actions", classes: "pl-2 pr-5 text-right" },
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
    ticket: {
      title: "",
      department: "",
      server_id: "",
      description: "",
      attachment: null,
    },
    error: "",
    attachment: null,
    fileURL: null,
    fileName: "",
    processing: false,
    openConfirmation: false,
    showLoader: false,
    ticketId: null,
    ticketStatus: null,
  },
  computed: {
    capitalizedDepartment() {
      return (department) => {
        return this.$label(department.charAt(0).toUpperCase() + department.slice(1));
      };
    },
  },
  methods: {
    truncateServerName(name) {
      const maxLength = 10; // Set the desired maximum length for truncation
      if (name.length > maxLength) {
        return name.substring(0, maxLength) + "...";
      }
      return name;
    },
    truncateServerIP(ip) {
      const maxLength = 12; // Set the desired maximum length for truncation
      if (ip.length > maxLength) {
        return ip.substring(0, maxLength) + "...";
      }
      return ip;
    },

    changeStatus(tab) {
      this.status = tab.status;
      this.per_page = 10;
      this.fetchTicket();
    },

    async fetchTicket(page = "") {
      this.refreshing = true;
      let url = `/user/tickets?page=${page}&per_page=${this.per_page}&status=${this.status}&search=${this.search}`;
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
    openConfirmationModal(ticketId, status) {
      this.openConfirmation = true;
      this.ticketId = ticketId;
      this.ticketStatus = status;
    },
    openModal() {
      this.open = true;
    },
    closeModal() {
      this.open = false;
      this.error = "";
      this.ticket.title = "";
      this.ticket.department = "";
      this.ticket.server_id = "";
      this.ticket.description = "";
      this.ticket.attachment = null;
      this.attachment = null;
      this.fileURL = null;
      this.fileName = "";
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
    handleFileUpload(event) {
      const selectedFile = event.target.files[0];
      if (selectedFile) {
        this.ticket.attachment = selectedFile;
        this.fileName = selectedFile.name;
        this.fileURL = URL.createObjectURL(selectedFile);
      }
    },
    async createTicket() {
      if (this.processing) return;
      this.processing = true;
      this.error = "";
      const formdata = new FormData();
      formdata.append("title", this.ticket.title);
      formdata.append("department", this.ticket.department);
      formdata.append("server_id", this.ticket.server_id);
      formdata.append("description", this.ticket.description);
      if (this.ticket.attachment) {
        formdata.append("attachment", this.ticket.attachment);
      }
      this.hideError();
      await this.$axios
        .post(`/user/tickets`, formdata)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.fetchTicket();
        })
        .catch(({ response }) => {
          // The dialog stays open, because what was written is only there. A toast would be behind it.
          if (response.status !== 422) {
            this.error = response.data?.message || this.$t("Something went wrong. Please try again.");
          }
          this.displayError(response.data);
        })
        .finally(() => {
          this.processing = false;
        });
    },
    async updateTicketStatus() {
      this.showLoader = true;
      await this.$axios
        .patch(`/user/tickets/${this.ticketId}/${this.ticketStatus}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.fetchTicket();
          this.closeModal();
        })
        .catch(({ response }) => {
          this.closeModal();
          this.$toast.error(response.data.message);
        });
    },
    async fetchServerData() {
      await this.$axios
        .get("/user/server-ids")
        .then(({ data }) => {
          this.serverData = data.server_ids;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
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
    this.fetchServerData();
    if (this.$route.query.create) {
      this.openModal();
      this.$router.replace({ name: "tickets" });
    }
  },
};
</script>
