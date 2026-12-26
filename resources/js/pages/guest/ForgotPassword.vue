<template>
  <GuestCard>
      <h2 class="text-2xl font-semibold tracking-tight">{{ $t("Forgot Password") }}</h2>
      <p class="text-xs mt-1 font-light text-muted-fg">
        {{ $t("Enter your email and we’ll send you a link to reset your password.") }}
      </p>
      <form
        class="space-y-4 mt-5"
        action="javascript:void(0)"
        @submit="forgotPassword()"
      >
        <div>
          <label
            for="email"
            class="block text-sm text-foreground required font-medium"
          >
            {{ $t("Email Address") }}
          </label>
          <div class="mt-1.5">
            <input
              id="email"
              name="email"
              type="email"
              :placeholder="$t('Enter Your Email')"
              v-model="email"
              class="field"
            />
            <small
              id="email_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>
        <div>
          <Button
            :disabled="processing"
            @click="handleSend" class="w-full mt-2">
            <Icon v-if="processing" name="spinner" class="animate-spin" />
            {{ processing ? $t("Please wait...") : $t("Send") }}
          </Button>

          <div class="text-center w-full mt-3">
            <div class="text-sm leading-6 text-muted-fg">
              <router-link
                :to="{ name: 'login' }"
                class="text-brand-text hover:text-brand-text font-medium"
              >
                {{ $t("Back to login") }}
              </router-link>
            </div>
          </div>
        </div>
      </form>
  </GuestCard>
</template>

<script>
export default {
  data() {
    return {
      email: "",
      processing: false,
      lastClicked: null,
    };
  },
  methods: {
    forgotPassword() {
      this.hideError();
      this.$axios
        .post("/forgot-password", {
          email: this.email,
        })
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.email = "";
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
