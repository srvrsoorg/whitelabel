<template>
  <GuestCard>
      <h2 class="text-2xl font-semibold tracking-tight">{{ $t("Set New Password") }}</h2>
      <p class="text-xs mt-1 font-light text-muted-fg">
        {{ $t("Your new password must be different from your old one.") }}
      </p>
      <form class="mt-4" action="javascript:void(0)" @submit="resetPassword()">
        <div>
          <label
            for="password"
            class="block text-sm text-foreground required font-medium"
          >
            {{ $t("New Password") }}
          </label>
          <div class="mt-1.5">
            <div class="relative">
              <input
                id="password"
                name="password"
                :type="showPassword ? 'text' : 'password'"
                :placeholder="$t('Enter Password')"
                v-model="user.password"
                :class="{ 'tracking-widest': !showPassword }"
                class="field placeholder:tracking-normal"
              />
              <PasswordVisibility
                :showPassword="showPassword"
                @toggle="showPassword = !showPassword"
              />
            </div>
            <small
              id="password_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>
        <div class="mt-4">
          <label
            for="password_confirmation"
            class="block text-sm text-foreground required font-medium"
          >
            {{ $t("Confirm Password") }}
          </label>
          <div class="mt-1.5">
            <div class="relative">
              <input
                id="password_confirmation"
                name="password_confirmation"
                :type="showConfirmPassword ? 'text' : 'password'"
                :placeholder="$t('Enter Confirm Password')"
                v-model="user.password_confirmation"
                :class="{ 'tracking-widest': !showConfirmPassword }"
                class="field placeholder:tracking-normal"
              />
              <PasswordVisibility
                :showPassword="showConfirmPassword"
                @toggle="showConfirmPassword = !showConfirmPassword"
              />
            </div>
            <small
              id="password_confirmation_message"
              class="error_message text-danger"
            ></small>
          </div>
        </div>
        <Button :disabled="processing" class="w-full mt-5">
          <Icon v-if="processing" name="spinner" class="animate-spin" />
          {{ processing ? $t("Please wait...") : $t("Save Password") }}
        </Button>
        <div class="mt-5 text-center text-sm">
          <router-link
            :to="{ name: 'login' }"
            class="text-brand-text"
            >{{ $t("Back to login") }}</router-link
          >
        </div>
      </form>
  </GuestCard>
</template>
  
  <script>
export default {
  data() {
    return {
      user: {
        token: this.$route.params.token,
        password: "",
        password_confirmation: "",
      },
      processing: false,
      showPassword: false,
      showConfirmPassword: false,
    };
  },
  methods: {
    async resetPassword() {
      this.hideError();
      this.processing = true;

      await this.$axios
        .post("/reset-password", this.user)
        .then(({ data }) => {
          this.$toast.success(data.message);
          this.$router.push({
            name: "login",
          });
        })
        .catch(({ response }) => {
          if (response !== undefined) {
            const { status, data } = response;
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
  
  
