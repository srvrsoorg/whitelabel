<template>
  <Modal
    :show="show && !confirming"
    :customClass="['max-w-xl']"
    modalTitle="Upgrade Server"
    modelIcon="rocket_launch"
    @closeModal="$emit('close')"
  >
    <div v-if="loading" role="status" aria-label="Loading plans">
      <Skeleton :count="4" height="h-12" />
    </div>
    <div v-else-if="message" class="py-4 text-center">
      <p class="text-tiny text-gray-600">{{ message }}</p>
      <Button v-if="canRetry" type="button" class="mt-4" @click="fetchPlans">
        Try Again
      </Button>
    </div>
    <p v-else-if="!plans.length" class="py-4 text-center text-tiny text-gray-600">
      There is no bigger plan for this server at the moment.
    </p>
    <template v-else>
      <p
        v-if="refusal"
        role="alert"
        class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-700"
      >
        {{ refusal }}
      </p>
      <div class="rounded-md bg-gray-50 px-4 py-3 text-sm">
        <p class="text-gray-500">Your current plan</p>
        <div class="mt-1 flex flex-wrap justify-between gap-x-4 gap-y-1 font-medium">
          <span>{{ describe(current) }}</span>
          <span>{{ formatMonthlyPrice(current.monthly) }} / month</span>
        </div>
      </div>

      <fieldset class="mt-4">
        <legend class="text-sm font-medium mb-2">Choose a bigger plan</legend>
        <div class="space-y-2 max-h-[45vh] overflow-y-auto custom-scrollbar p-0.5">
          <label
            v-for="plan in plans"
            :key="plan.id"
            :class="[
              'flex items-center gap-3 rounded-md border px-4 py-3 text-sm',
              selected?.id === plan.id ? 'border-custom-500 bg-custom-50' : 'border-gray-200',
              plan.enough_credits ? 'cursor-pointer' : 'cursor-not-allowed bg-gray-50',
            ]"
          >
            <input
              v-model="selected"
              type="radio"
              name="upgrade-plan"
              :value="plan"
              :disabled="!plan.enough_credits"
              class="text-custom-500 focus:ring-custom-500 disabled:opacity-40"
            />
            <span class="flex flex-1 flex-wrap justify-between gap-x-4 gap-y-1">
              <span :class="plan.enough_credits ? 'font-medium' : 'text-gray-500'">
                {{ describe(plan) }}
              </span>
              <span :class="plan.enough_credits ? 'font-medium' : 'text-gray-500'">
                {{ formatMonthlyPrice(plan.monthly) }} / month
              </span>
              <span v-if="!plan.enough_credits" class="w-full text-xs text-red-600">
                Not enough credits for this plan.
              </span>
            </span>
          </label>
        </div>
      </fieldset>

      <p v-if="!hasEnoughForAll" class="mt-3 text-sm text-gray-600">
        You have {{ formatCurrency(credits) }} in credits.
        <router-link
          :to="{ name: 'wallet' }"
          :class="[linkClass, 'font-medium underline']"
        > Add Credits
        </router-link>
      </p>

      <div class="mt-5 flex justify-end gap-3">
        <button
          type="button"
          class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
          @click="$emit('close')"
        >
          Cancel
        </button>
        <Button type="button" :disabled="!selected" @click="confirming = true">
          Continue
        </Button>
      </div>
    </template>
  </Modal>

  <Confirmation
    :show="show && confirming"
    :showLoader="starting"
    confirmationTitle="Upgrade this server?"
    btnBgColor="bg-[#FFB74D]"
    submitBtnTitle="Upgrade Now"
    @confirm="startUpgrade"
    @closeModal="closeConfirmation"
  >
    <template #icon>
      <span class="material-symbols-outlined text-orange-600 text-[22px]">
        rocket_launch
      </span>
    </template>
    <template #content>
      <dl v-if="selected" class="divide-y divide-gray-100 text-sm">
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2 text-gray-500">
          <dt>Now: {{ describe(current) }}</dt>
          <dd>{{ formatMonthlyPrice(current.monthly) }} / month</dd>
        </div>
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-2 font-medium text-gray-900">
          <dt>New: {{ describe(selected) }}</dt>
          <dd>{{ formatMonthlyPrice(selected.monthly) }} / month</dd>
        </div>
      </dl>
      <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-gray-600">
        <li>
          Your server and your websites will be offline during the upgrade. This
          usually takes 1 to 10 minutes, or longer if you have a
          lot of data.
        </li>
        <li class="font-medium text-gray-900">
          You cannot go back to a smaller plan.
        </li>
        <li>The new price starts when the upgrade is finished.</li>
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
    linkClass() {
      return this.isLightColor ? "text-custom-700" : "text-custom-500";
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
      return `${cores} ${cores === 1 ? "Core" : "Cores"} · ${ram} GB RAM · ${disk_gb} GB Disk`;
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
          response?.data?.message || "The plans could not be loaded. Please try again in a moment.";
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
          response?.data?.message || "The upgrade could not be started. Please try again.";
        this.fetchPlans();
      } finally {
        this.starting = false;
      }
    },
  },
};
</script>
