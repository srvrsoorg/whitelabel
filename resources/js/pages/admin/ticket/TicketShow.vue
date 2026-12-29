<template>
  <Breadcrumb :breadcrumb="breadcrumb" />
  <div
    :class="tickets && tickets.status === 'open' ? 'xs:flex' : 'flex'"
    class="items-center justify-between mb-3.5"
  >
    <div class="">
      <router-link
        :to="{ name: 'admintickets' }"
        class="text-brand-text flex items-center gap-1.5 text-sm font-medium"
      >
        <Icon name="back" />
        <span>{{ $t("Back to Tickets") }}</span>
      </router-link>
    </div>
    <div class="flex flex-wrap items-center justify-end gap-2 xs:mt-0 mt-3">
      <Button v-if="tickets"
        @click="openConfirmation(tickets)"
       :variant="tickets.status === 'open' ? 'danger' : 'neutral'">
        {{
          tickets && tickets.status === "open" ? $t("Close Ticket") : $t("Open Ticket")
        }}
      </Button>
      <RefreshButton :loading="refreshing" @click="fetchMessage" />
      <button type="button" class="btn btn-neutral btn-icon xl:hidden" :aria-label="$t('Ticket Details')" @click="toggle">
        <Icon name="info" />
      </button>
    </div>
  </div>
  <div class="flex xl:gap-5">
    <div class="element flex min-w-0 flex-1 flex-col">
      <div class="panel flex min-h-80 flex-1 flex-col overflow-hidden">
        <div v-if="loadingTicket" class="panel-head"><Skeleton class="w-10" /><Skeleton class="h-5 w-48" /></div>
        <div v-if="tickets" class="panel-head">
          <span class="font-mono text-sm text-muted-fg">#{{ tickets.id }}</span>
          <h1 class="min-w-0 flex-1 truncate font-semibold" v-tooltip="tickets.title">{{ tickets.title }}</h1>
        </div>
        <perfectScrollbar class="flex-1 p-5" ref="scrollBottom">
          <template v-if="replyData.length > 0">
            <div v-for="reply in replyData" :key="reply" class="text-sm">
              <div
                v-if="reply.support_agent_id === null"
                class="flex items-start gap-3 mb-5"
              >
                <div class="w-9 h-9 min-w-9 min-h-9 rounded-full" v-if="user">
                  <UserAvatar
                    v-tooltip="user.email"
                    :src="user.avatar"
                    :name="user.name"
                    class="h-9 w-9 text-sm"
                  />
                </div>
                <div class="w-9 h-9 min-w-9 min-h-9 rounded-full" v-else>
                  <UserAvatar :name="$t('Customer')" class="h-9 w-9 text-sm" />
                </div>
                <div class="flex sm:max-w-[80%] flex-col space-y-2">
                  <div class="flex gap-3 items-center">
                    <h1 class="font-medium">{{ $t("Customer") }}</h1>
                    <span class="text-sm text-muted-fg">{{
                      reply.created_at_human
                    }}</span>
                  </div>
                  <div
                    class="border border-line bg-muted/50 text-sm text-wrap [overflow-wrap:anywhere] rounded-lg p-3 min-w-fit"
                  >
                    <p v-html="formatReplyText(reply.reply)" class=""></p>
                    <button
                      v-if="reply.attachment !== null"
                      @click="openImage(reply)"
                      class="flex items-center whitespace-nowrap gap-1.5 my-1 text-brand-text"
                    >
                      <div class="max-w-28 max-h-28 overflow-hidden">
                        <img
                          :src="reply.attachment"
                          :alt="$t('no image')"
                          class="object-cover w-full h-full"
                        />
                      </div>
                    </button>
                  </div>
                </div>
              </div>
              <div
                v-else-if="reply.support_agent_id !== null"
                class="flex justify-end mb-5"
              >
                <div class="flex justify-end items-start gap-3">
                  <div class="flex sm:max-w-[80%] flex-col space-y-2">
                    <div class="flex flex-wrap justify-end items-center gap-3">
                      <span class="whitespace-nowrap text-sm text-muted-fg">{{
                        reply.created_at_human
                      }}</span>
                      <h1 class="whitespace-nowrap text-end font-medium">{{ reply.support_agent.name }}</h1>
                    </div>
                    <div
                      class="ml-auto w-fit bg-brand/10 text-sm text-wrap [overflow-wrap:anywhere] rounded-lg p-3 px-4"
                    >
                      <p v-html="formatReplyText(reply.reply)" class=""></p>
                      <button
                        v-if="reply.attachment !== null"
                        @click="openImage(reply)"
                        class="flex items-center gap-1.5 my-1 text-brand-text"
                      >
                        <div class="max-w-28 max-h-28 overflow-hidden">
                          <img
                            :src="reply.attachment"
                            :alt="$t('no image')"
                            class="object-cover w-full h-full"
                          />
                        </div>
                      </button>
                    </div>
                  </div>
                  <div
                    class="w-9 h-9 min-w-9 min-h-9 rounded-full"
                    v-if="reply.support_agent"
                  >
                    <UserAvatar
                      v-tooltip="reply.support_agent.email"
                      :src="reply.support_agent.avatar"
                      :name="reply.support_agent.name"
                      class="h-9 w-9 text-sm"
                    />
                  </div>
                </div>
              </div>
            </div>
          </template>
          <TicketSkeleton v-else-if="loadingReplies" />
          <div v-else class="flex justify-center">
            <p class="text-muted-fg text-sm">{{ $t("No replies yet") }}</p>
          </div>
        </perfectScrollbar>
      </div>

      <div
        v-if="tickets && tickets.status !== 'closed'"
        class="panel mt-4 flex items-end gap-2 p-3"
      >
        <div class="flex items-end gap-2">
          <div class="relative cursor-pointer">
            <input
              @change="handleFileUpload"
              type="file"
              ref="fileInput"
              accept=".jpeg,.jpg,.png,.webp"
              id="attachment" :aria-label="$t('Attachment')"
              class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
            />
            <button
              @click.prevent="triggerFileInput"
              class="flex h-9 w-9 items-center justify-center rounded-md text-muted-fg hover:bg-muted hover:text-foreground" :aria-label="$t('Attachment')"
            >
              <span class="inline-flex"><Icon name="attachment" :size="18" /></span>
            </button>
          </div>
          <div v-if="fileURL" class="flex flex-col ml-2">
            <div class="relative max-w-24">
              <button
                type="button"
                :aria-label="$t('Remove')"
                class="absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full border border-line bg-card text-danger hover:bg-muted"
                @click="removeAttachment"
              >
                <Icon name="close" :size="12" />
              </button>
              <img
                :src="fileURL"
                :alt="$t('Selected Image')"
                class="h-16 border rounded-lg p-2"
              />
            </div>
          </div>
        </div>
        <div class="min-w-0 flex-1">
          <textarea
            id="attachment"
            name="attachment"
            ref="sendReply"
            @input="adjustTextareaHeight"
            v-model="sendReply.reply"
            cols="30"
            rows="1"
            @keydown="checkCtrlEnter"
            :placeholder="$t('Type your message...')"
            :aria-label="$t('Message')"
            class="auto-resize block w-full rounded-md bg-transparent py-2 text-sm placeholder:truncate placeholder:text-muted-fg focus:ring-0"
            style="border: none; outline: none"
          ></textarea>
        </div>

        <div class="flex justify-center items-end">
          <Button
            :disabled="!isFormValid || processing"
            @click="sendMessage">
            <Icon :name="processing ? 'spinner' : 'send'" :class="{ 'animate-spin': processing }" />
            <span class="max-xs:sr-only">{{ processing ? $t("Please wait") : $t("Send") }}</span>
          </Button>
        </div>
      </div>

      <div v-if="tickets && tickets.status == 'closed'" class="mt-5">
        <span
          class="text-danger bg-danger/10 p-2.5 flex gap-1.5 rounded-md text-xs font-medium"
          ><p class="font-medium">{{ $t("Note:") }}</p>
          {{ $t("If you want to send a message, you should first open a ticket to get started.") }}
        </span>
      </div>

      <div class="flex items-center">
        <small
          id="attachment_message"
          class="text-danger error_message text-xs block"
        ></small>
      </div>
    </div>
    <TicketInfo :ticket="tickets" :loading="loadingTicket" showUser :showData="open" @toggleMenu="open = false" />
  </div>
  <Confirmation
    :show="openConfirmModal"
    @closeModal="closeModal"
    :showLoader="showLoader"
    :confirmationTitle="confirmationTitle"
    :submitBtnTitle="$t('Yes, I\'m sure')"
    @confirm="updateTicketSatus"
  >
    <template #icon>
      <span class="inline-flex text-danger"
        ><Icon name="confirmation_number" :size="18" /></span>
    </template>
    <template #content>
      <p v-if="!tickets || tickets.status === 'closed'" class="text-sm text-muted-fg">
        {{ $t("Would you like to open the ticket?") }}
      </p>
      <p
        class="mb-5 text-sm font-medium"
        v-if="tickets && tickets.status !== 'closed'"
      >
        {{ $t("Once closed, the ticket will be marked as resolved.") }}
      </p>
    </template>
  </Confirmation>
  <Modal
    :show="openModal"
    @closeModal="closeModal"
    :customClass="['md:max-w-3xl']"
  >
    <div class="">
      <img :src="imageUrl" class="w-full h-full mx-auto" alt="" />
    </div>
  </Modal>
</template>
  
  <script>
import TicketInfo from "@/components/TicketInfo.vue";
import TicketSkeleton from "@/components/TicketSkeleton.vue";
export default {
  name: "TicketShow",
  components: {
    TicketInfo,
    TicketSkeleton,
  },
  data() {
    return {
      breadcrumb: {
        title: "Tickets",
        icon: "confirmation_number",
        pages: [
          {
            name: "Ticket",
            path:{name : 'admintickets'}
          },
          {
            name: "View",
          },
        ],
      },
      open: false,
      status: null,
      openModal: false,
      imageUrl: null,
      tickets: null,
      replyData: [],
      open: false,
      sendReply: {
        reply: "",
        attachment: null,
      },
      fileURL: null,
      fileName: "",
      processing: false,
      openConfirmModal: false,
      showLoader: false,
      confirmationTitle: "",
      processing: false,
      interval: null,
      user: "",
      refreshing: false,
      loadingTicket: true,
      loadingReplies: true,
    };
  },
  computed: {
    isFormValid() {
      return this.sendReply.reply.trim() !== "" || this.fileURL !== null;
    },
  },

  methods: {
    toggle() {
      this.open = !this.open;
    },
    async fetchTicketShow() {
      await this.$axios
        .get(`/admin/tickets/${this.$route.params.id}`)
        .then(({ data }) => {
          this.tickets = data.ticket;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.loadingTicket = false;
        });
    },
    async fetchMessage() {
      this.refreshing = true;
      await this.$axios
        .get(`/admin/tickets/${this.$route.params.id}/replies`)
        .then(({ data }) => {
          this.replyData = data.replies.replies;
          this.user = data.user;
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.refreshing = false;
          this.loadingReplies = false;
        });
    },
    async sendMessage() {
      this.hideError();
      this.processing = true;
      const formData = new FormData();
      formData.append("reply", this.sendReply.reply);
      if (this.sendReply.attachment) {
        formData.append("attachment", this.sendReply.attachment);
      }
      await this.$axios
        .post(`/admin/tickets/${this.$route.params.id}/reply`, formData)
        .then(({ data }) => {
          this.removeAttachment();
          this.sendReply.reply = "";
          this.fetchMessage();
          this.scrollbottom();
          this.resetTextareaHeight();
        })
        .catch(({ response }) => {
          if (response.status !== 422) {
            this.$toast.error(response.data.message);
          }
          this.displayError(response.data);
        })
        .finally(() => {
          this.processing = false;
        });
    },
    triggerFileInput() {
      this.$refs.fileInput.click();
    },
    removeAttachment() {
      this.sendReply.attachment = null;
      this.fileName = null;
      this.fileURL = null;
      this.$refs.fileInput.value = null;
    },
    handleFileUpload(event) {
      const selectedFile = event.target.files[0];
      const validTypes = ["image/jpeg", "image/jpg", "image/png", "image/webp"];
      if (selectedFile && validTypes.includes(selectedFile.type)) {
        this.sendReply.attachment = selectedFile;
        this.fileName = selectedFile.name;
        this.fileURL = URL.createObjectURL(selectedFile);
        this.$refs.sendReply.focus();
      }
    },
    checkCtrlEnter(event) {
      if (event.ctrlKey && event.key === "Enter") {
        if (this.isFormValid && !this.processing) {
          this.sendMessage();
        }
      }
    },
    formatReplyText(text) {
      if (!text) return ""; // Return an empty string if text is null or undefined

      // Function to escape HTML characters
      const escapeHTML = (str) => {
        return str
          .replace(/&/g, "&amp;")
          .replace(/</g, "&lt;")
          .replace(/>/g, "&gt;")
          .replace(/"/g, "&quot;")
          .replace(/'/g, "&#39;");
      };
      let escapedText = escapeHTML(text);
      escapedText = escapedText.replace(/(\r\n|\n|\r|\s){2,}/g, "\n").trim();
      return escapedText.replace(/\n/g, "<br>");
    },
    scrollbottom() {
      this.$nextTick(() => {
        if (this.$refs.scrollBottom && this.$refs.scrollBottom.$el) {
          this.$refs.scrollBottom.$el.scrollTop =
            this.$refs.scrollBottom.$el.scrollHeight;
        }
      });
    },
    adjustTextareaHeight(event) {
      const textarea = event.target;
      textarea.style.height = "auto"; // Reset the height to auto
      textarea.style.height = `${textarea.scrollHeight}px`; // Set the height to the scroll height
    },
    resetTextareaHeight() {
      const textarea = this.$refs.sendReply;
      if (textarea) {
        textarea.style.height = "auto"; // Reset the height to auto
      }
    },
    openConfirmation(ticket) {
      this.openConfirmModal = true;
      if (ticket.status === "closed") {
        this.confirmationTitle = this.$t("Open Ticket");
        this.status = "open";
      } else {
        this.confirmationTitle = this.$t("Close Ticket");
        this.status = "closed";
      }
    },
    closeModal() {
      this.openConfirmModal = false;
      this.showLoader = false;
      this.confirmationTitle = "";
      this.imageUrl = null;
      this.openModal = false;
    },
    async updateTicketSatus() {
      this.showLoader = true;
      await this.$axios
        .patch(`/admin/tickets/${this.$route.params.id}/${this.status}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.closeModal();
          this.$router.push({ name: "admintickets" });
        })
        .catch(({ response }) => {
          this.closeModal();
          this.$toast.error(response.data.message);
        })
        .finally(() => {
          this.showLoader = false;
        });
    },
    openImage(reply) {
      this.openModal = true;
      this.imageUrl = reply.attachment;
    },
    clearIntervalIfNeeded() {
      if (this.interval) {
        clearInterval(this.interval);
        this.interval = null;
      }
    },
  },
  mounted() {
    this.fetchTicketShow();
    this.fetchMessage();
    setTimeout(() => {
      this.scrollbottom();
    }, 500);
    this.interval = setInterval(this.fetchMessage, 60000);
  },
  beforeDestroy() {
    // Clear the interval when the route is about to change
    this.clearIntervalIfNeeded();
  },
  beforeRouteLeave(to, from, next) {
    // Clear the interval when the route is about to change
    this.clearIntervalIfNeeded();
    next();
  },
};
</script>
  
  <style>
.element {
  height: calc(100vh - 11rem);
}
textarea.auto-resize {
  height: auto;
  max-height: 8rem; /* Adjust this value to set the maximum height for 5 rows */
  overflow-y: auto;
  resize: none; /* Prevent manual resizing */
}
</style>
  
