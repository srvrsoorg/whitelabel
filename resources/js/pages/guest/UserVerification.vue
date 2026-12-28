<template>
  <GuestCard role="status" icon="spinner" :title="$t('Verifying your email address...')" :text="$t('This may take a few seconds.')" />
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
