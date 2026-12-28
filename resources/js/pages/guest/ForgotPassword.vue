<template>
  <GuestCard v-if="sentTo" icon="mail" :title="$t('Check your email')" :text="$t('You will get a link at {email} in a moment. It works for 60 minutes.', { email: sentTo })">
    <template #foot>
      <router-link :to="{ name: 'login' }" class="guest-link inline-flex items-center gap-1.5">
        <Icon name="back" /> {{ $t("Back to login") }}
      </router-link>
    </template>
  </GuestCard>
  <GuestCard v-else :title="$t('Forgot your password?')" :text="$t('We will email you a link to set a new one.')">
    <form class="mt-6 space-y-5" action="javascript:void(0)" @submit="forgotPassword()">
      <GuestField v-model="email" name="email" type="email" :label="$t('Email')" :placeholder="$t('Enter Your Email')" autocomplete="username" autofocus />
      <Button :disabled="processing" class="w-full">
        <Icon v-if="processing" name="spinner" class="animate-spin" />
        {{ processing ? $t("Please wait...") : $t("Send Link") }}
      </Button>
    </form>
    <template #foot>
      <router-link :to="{ name: 'login' }" class="guest-link inline-flex items-center gap-1.5">
        <Icon name="back" /> {{ $t("Back to login") }}
      </router-link>
    </template>
  </GuestCard>
</template>

<script>
import GuestField from "@/components/layout/GuestField.vue";

export default {
  components: { GuestField },
  data() {
    return {
      email: "",
      processing: false,
      sentTo: null,
    };
  },
  methods: {
    forgotPassword() {
      this.hideError();
      this.processing = true;
      this.$axios
        .post("/forgot-password", {
          email: this.email,
        })
        .then(() => {
          this.sentTo = this.email;
        })
        .catch((error) => {
          if (error.response !== undefined) {
            const { status, data } = error.response;
            if (status === 422) {
              this.displayError(data);
            } else {
              this.$toast.error(data.message);
            }
          }
        })
        .finally(() => {
          this.processing = false;
        });
    },
  },
};
</script>
