<template>
  <Modal
    :show="show && !confirming"
    :customClass="['max-w-xl']"
    :modalTitle="$t('Upgrade Server')"
    modelIcon="rocket_launch"
    @closeModal="$emit('close')"
  >
    <div v-if="loading" role="status" :aria-label="$t('Loading plans')" class="space-y-3">
      <Skeleton v-for="n in 4" :key="n" class="h-12" />
    </div>
    <div v-else-if="message" class="py-4 text-center">
      <p class="text-sm text-muted-fg">{{ message }}</p>
      <Button v-if="canRetry" type="button" @click="fetchPlans" class="mt-4">
        {{ $t("Try Again") }}
      </Button>
    </div>
    <p v-else-if="!plans.length" class="py-4 text-center text-sm text-muted-fg">
      {{ $t("There is no bigger plan for this server at the moment.") }}
    </p>
    <template v-else>
      <p
        v-if="refusal"
        role="alert"
        class="mb-4 rounded-md bg-danger/10 px-4 py-3 text-sm text-danger"
      >
        {{ refusal }}
      </p>
      <div class="rounded-md bg-muted px-4 py-3 text-sm">
        <p class="text-muted-fg">{{ $t("Your current plan") }}</p>
        <div class="mt-1 flex flex-wrap justify-between gap-x-4 gap-y-1 font-medium">
          <span>{{ describe(current) }}</span>
          <span>{{ $t("{price} / month", { price: formatMonthlyPrice(current.monthly) }) }}</span>
        </div>
      </div>

      <fieldset class="mt-4">
        <legend class="text-sm font-medium mb-2">{{ $t("Choose a bigger plan") }}</legend>
        <div class="space-y-2 max-h-[45vh] overflow-y-auto custom-scrollbar p-0.5">
          <label
            v-for="plan in plans"
            :key="plan.id"
            :class="[
              'flex items-center gap-3 rounded-md border px-4 py-3 text-sm',
              selected?.id === plan.id ? 'border-brand bg-brand/10' : 'border-line',
              plan.enough_credits ? 'cursor-pointer' : 'cursor-not-allowed bg-muted',
            ]"
          >
            <input
              v-model="selected"
              type="radio"
              name="upgrade-plan"
              :value="plan"
              :disabled="!plan.enough_credits"
              class="text-brand-text focus:ring-brand disabled:opacity-40"
            />
            <span class="flex flex-1 flex-wrap justify-between gap-x-4 gap-y-1">
              <span :class="plan.enough_credits ? 'font-medium' : 'text-muted-fg'">
                {{ describe(plan) }}
              </span>
              <span :class="plan.enough_credits ? 'font-medium' : 'text-muted-fg'">
                {{ $t("{price} / month", { price: formatMonthlyPrice(plan.monthly) }) }}
              </span>
              <span v-if="!plan.enough_credits" class="w-full text-xs text-danger">
                {{ $t("Not enough credits for this plan.") }}
              </span>
            </span>
          </label>
        </div>
      </fieldset>

      <p v-if="!hasEnoughForAll" class="mt-3 text-sm text-muted-fg">
        {{ $t("You have {amount} in credits.", { amount: formatCurrency(credits) }) }}
        <router-link
          :to="{ name: 'wallet' }"
          class="font-medium text-brand-text underline"
        >{{ $t("Add Credits") }}
        </router-link>
      </p>

      <div class="mt-5 flex flex-wrap justify-end gap-3">
        <button
          type="button"
          class="btn btn-neutral"
          @click="$emit('close')"
        >
          {{ $t("Cancel") }}
        </button>
        <Button type="button" :disabled="!selected" @click="confirming = true">
          {{ $t("Continue") }}
        </Button>
      </div>
    </template>
  </Modal>

  <Confirmation
    :show="show && confirming"
    :showLoader="starting"
    :confirmationTitle="$t('Upgrade this server?')"
    btnBgColor="bg-warning"
    :submitBtnTitle="$t('Upgrade Now')"
    @confirm="startUpgrade"
    @closeModal="closeConfirmation"
  >
    <template #icon>
      <span class="inline-flex text-warning"><Icon name="rocket_launch" :size="18" /></span>
    </template>
    <template #content>
      <dl v-if="selected" class="divide-y divide-line text-sm">
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2 text-muted-fg">
          <dt>{{ $t("Now: {plan}", { plan: describe(current) }) }}</dt>
          <dd>{{ $t("{price} / month", { price: formatMonthlyPrice(current.monthly) }) }}</dd>
        </div>
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2 font-medium text-foreground">
          <dt>{{ $t("New: {plan}", { plan: describe(selected) }) }}</dt>
          <dd>{{ $t("{price} / month", { price: formatMonthlyPrice(selected.monthly) }) }}</dd>
        </div>
      </dl>
      <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-muted-fg">
        <li>
          {{ $t("Your server and your websites will be offline during the upgrade. This usually takes 1 to 20 minutes, or longer if you have a lot of data.") }}
        </li>
        <li class="font-medium text-foreground">
          {{ $t("You cannot go back to a smaller plan.") }}
        </li>
        <li>{{ $t("The new price starts when the upgrade is finished.") }}</li>
      </ul>
    </template>
  </Confirmation>
</template>

<script>
export default {
  name: "UpgradeServer",
  props: {
    serverId: {
      type: [Number, String],
      required: true,
    },
    show: {
      type: Boolean,
      default: false,
    },
  },
  emits: ["close", "started"],
  data() {
    return {
      loading: false,
      message: "",
      canRetry: false,
      // Why the upgrade did not start. A toast would be behind this window.
      refusal: "",
      credits: 0,
      current: null,
      plans: [],
      selected: null,
      confirming: false,
      starting: false,
    };
  },
  computed: {
    hasEnoughForAll() {
      return this.plans.every((plan) => plan.enough_credits);
    },
  },
  watch: {
    show(isOpen) {
      if (!isOpen) return;
      this.refusal = "";
      this.fetchPlans();
    },
  },
  methods: {
    describe({ cores, ram_mb, disk_gb }) {
      const ram = Number((ram_mb / 1024).toFixed(1));
      return this.$t("{n} Core · {ram} GB RAM · {disk} GB Disk | {n} Cores · {ram} GB RAM · {disk} GB Disk", { ram, disk: disk_gb }, cores);
    },
    async fetchPlans() {
      this.loading = true;
      this.message = "";
      this.canRetry = false;
      this.confirming = false;
      this.selected = null;
      try {
        const { data } = await this.$axios.get(`/servers/${this.serverId}/upgrade`);
        this.credits = data.credits;
        this.current = data.current;
        this.plans = data.plans;
      } catch ({ response }) {
        this.plans = [];
        this.message =
          response?.data?.message || this.$t("The plans could not be loaded. Please try again in a moment.");
        this.canRetry = response?.status !== 409;
      } finally {
        this.loading = false;
      }
    },
    closeConfirmation() {
      if (this.starting) return;
      this.confirming = false;
      this.$emit("close");
    },
    async startUpgrade() {
      this.starting = true;
      this.refusal = "";
      try {
        const { data } = await this.$axios.post(`/servers/${this.serverId}/upgrade`, {
          plan_id: this.selected.id,
          // The price the customer saw: the backend refuses when it has changed.
          monthly: this.selected.monthly,
        });
        this.$toast.success(data.message);
        this.confirming = false;
        this.$emit("started");
        this.$emit("close");
      } catch ({ response }) {
        this.refusal =
          response?.data?.message || this.$t("The upgrade could not be started. Please try again.");
        this.fetchPlans();
      } finally {
        this.starting = false;
      }
    },
  },
};
</script>
