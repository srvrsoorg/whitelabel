<template>
  <TransitionRoot as="template" :show="showData">
    <Dialog as="div" class="relative z-[1000] xl:hidden" @close="$emit('toggleMenu')">
      <div class="fixed inset-0 bg-black/50" />
      <div class="fixed inset-0 flex justify-end">
        <DialogPanel class="relative w-80 max-w-[90vw] overflow-y-auto border-l border-line bg-background p-4 pt-14">
          <button
            type="button"
            :aria-label="$t('Close')"
            class="absolute right-3 top-3 flex h-9 w-9 items-center justify-center rounded-md text-muted-fg hover:bg-muted hover:text-foreground"
            @click="$emit('toggleMenu')"
          >
            <Icon name="close" :size="18" />
          </button>
          <TicketInfoCards :cards="cards" :loading="loading" />
        </DialogPanel>
      </div>
    </Dialog>
  </TransitionRoot>
  <aside class="hidden w-80 flex-shrink-0 xl:block">
    <TicketInfoCards :cards="cards" :loading="loading" />
  </aside>
</template>

<script>
import { Dialog, DialogPanel, TransitionRoot } from "@headlessui/vue";
import TicketInfoCards from "@/components/TicketInfoCards.vue";

export default {
  name: "TicketInfo",
  components: { Dialog, DialogPanel, TicketInfoCards, TransitionRoot },
  props: {
    ticket: { type: Object, default: null },
    loading: Boolean,
    showUser: Boolean,
    showData: Boolean,
  },
  emits: ["toggleMenu"],
  computed: {
    cards() {
      if (!this.ticket) return [];
      const { user, server } = this.ticket;
      return [
        {
          title: "Ticket Details",
          icon: "confirmation_number",
          rows: [
            { label: "Department", value: this.$label(this.ticket.department.charAt(0).toUpperCase() + this.ticket.department.slice(1)) },
            { label: "Created At", value: this.formatDate(this.ticket.created_at) },
          ],
        },
        this.showUser && user && {
          title: "User",
          icon: "person",
          rows: [
            { label: "Name", value: user.name },
            { label: "Email", value: user.email },
          ],
        },
        server && {
          title: "Server Details",
          icon: "dns",
          status: String(server.agent_status),
          rows: [
            { label: "IP", value: this.serverIp(server) || this.$t("No IP address yet") },
            { label: "Name", value: server.name },
          ],
        },
      ].filter(Boolean);
    },
  },
};
</script>
