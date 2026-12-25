<template>
  <Confirmation
    :show="show"
    :showLoader="deleting"
    confirmationTitle="Delete Server"
    submitBtnTitle="Yes, I'm Sure"
    @confirm="deleteServer"
    @closeModal="$emit('close')"
  >
    <template #icon>
      <span class="inline-flex text-danger"><Icon name="dns" :size="18" /></span>
    </template>
    <template #content>
      <span class="text-sm text-muted-fg">
        Are you sure you want to delete your server?
      </span>
      <div class="pt-1 xs:flex items-center gap-2 my-4">
        <p class="text-sm font-medium text-foreground min-w-52">Server Name</p>
        <p class="text-muted-fg text-sm truncate">{{ server?.name || "-" }}</p>
      </div>
      <div class="xs:flex items-center gap-2 my-5">
        <p class="text-sm font-medium text-foreground min-w-52">Server IP</p>
        <p class="text-muted-fg text-sm">{{ server?.ip || "-" }}</p>
      </div>
      <hr />
      <p class="my-5 mt-4 font-medium text-sm">
        Once you delete your server, all your data will be lost and you won't be
        able to recover it later. Please make sure that you have backups of your
        data before you delete it.
      </p>
    </template>
  </Confirmation>
</template>

<script>
export default {
  name: "DeleteServer",
  props: {
    server: {
      type: Object,
      default: null,
    },
    show: {
      type: Boolean,
      default: false,
    },
  },
  emits: ["close", "deleted"],
  data() {
    return {
      deleting: false,
    };
  },
  methods: {
    async deleteServer() {
      this.deleting = true;
      try {
        const { data } = await this.$axios.delete(`/servers/${this.server.id}`);
        this.$toast.success(data.message);
        this.$emit("deleted");
      } catch ({ response }) {
        this.$toast.error(
          response?.data?.message || "The server could not be deleted. Please try again."
        );
      } finally {
        this.deleting = false;
        this.$emit("close");
      }
    },
  },
};
</script>
