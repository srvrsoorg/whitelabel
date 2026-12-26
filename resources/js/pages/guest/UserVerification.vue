<template>
  <GuestCard>
    <div role="status" class="py-6 text-center">
      <span class="icon-tile mx-auto h-12 w-12"><Icon name="spinner" :size="24" class="animate-spin" /></span>
      <h1 class="mt-5 text-xl font-semibold tracking-tight">{{ $t("Verifying your email address...") }}</h1>
      <p class="mt-2 text-sm text-muted-fg">{{ $t("This may take a few seconds.") }}</p>
    </div>
  </GuestCard>
</template>
<script>
import { useAuthStore } from "@/store/auth";
import { mapState, mapActions } from "pinia";
export default {
  name: "UserVerification",
  data() {
    return {};
  },
  computed: {
    ...mapState(useAuthStore, ["user", "authenticated"]),
  },
  methods: {
    ...mapActions(useAuthStore, ["getUser"]),
    async verify() {
      let key = this.$route.params.key;
      await this.$axios
        .get(`/verify/${key}`)
        .then(({ data }) => {
          this.$toast.success(data.message);
          if (this.authenticated) {
            this.getUser();
            this.$router.push({ name: "dashboard" });
          } else {
            this.$router.push({ name: "login" });
          }
        })
        .catch(({ response }) => {
          this.$toast.error(response.data.message);
            this.$router.push({ name: "login" });
        });
    },
  },
  created() {
    this.verify();
  },
};
</script>
