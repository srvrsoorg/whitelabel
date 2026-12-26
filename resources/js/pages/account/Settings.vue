<template>
    <Breadcrumb :breadcrumb="breadcrumb" />
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Settings") }}</h1>
    <div class="panel mt-5 md:w-4/5 xl:w-3/5">
        <div class="panel-head">
      <span class="icon-tile"><Icon name="settings" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Confirmation Popup Timer") }}</h2>
    </div>
        <div class="p-5">
            <div class="">
                    <p class="text-muted-fg text-sm mt-1 mb-4">
                       {{ $t("Customize the countdown timer for confirmation popups by setting a delay between 0-5 seconds. This setting applies only to popups that include a timer, allowing you to control how long you must wait before confirming an action.") }}
                    </p>
                        <div class="w-full">
                            <div>
                                <div class="space-y-1.5">
                                    <div>
                                        <label
                                            for="secs"
                                            class="font-medium sm:text-nowrap text-sm"
                                            >{{ $t("Confirmation Timer (Seconds)") }}</label
                                        >
                                    </div>

                                    <div>
                                        <select
                                            id="secs"
                                            v-model="secs"
                                            class="field mt-1"
                                        >
                                            <option value="0">{{ $t("{n} second | {n} seconds", 0) }}</option>
                                            <option value="1">{{ $t("{n} second | {n} seconds", 1) }}</option>
                                            <option value="2">{{ $t("{n} second | {n} seconds", 2) }}</option>
                                            <option value="3">{{ $t("{n} second | {n} seconds", 3) }}</option>
                                            <option value="4">{{ $t("{n} second | {n} seconds", 4) }}</option>
                                            <option value="5">{{ $t("{n} second | {n} seconds", 5) }}</option>
                                        </select>
                                        <small
                                            class="text-danger error_message"
                                            id="secs_message"
                                        ></small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap justify-end gap-3 mt-5">
                            <button @click="openConfirmationModal()" type="button" class="btn btn-neutral">
                                {{ $t("Show Demo") }}
                            </button>
                            <Button @click="updateTimer()" :disabled="updating">
                                <Icon v-if="updating" name="spinner" class="animate-spin" />
                                {{ updating ? $t("Please wait...") : $t("Update") }}
                            </Button>
                        </div>
            </div>
        </div>
    </div>
    <Confirmation
        :confirmationTitle="$t('Demo Popup')"
        :submitBtnTitle="$t('Yes, I\'m sure')"
        :showLoader="showConfirmLoader"
        :show="showConfirmation"
        @confirm="updateTimer"
        :timerValue="secs"
        @closeModal="closeConfirmationModal"
    >
        <template #icon>
            <Icon name="warning" class="text-danger" />
        </template>
        <template #content>
            <p class="text-sm text-muted-fg">
                <span>{{ $t("This is a demo popup to preview the confirmation process.") }}</span>
            </p>
            <p class="text-sm text-muted-fg mt-1">
                <span>{{ $t("Are you sure you want to move forward?") }}</span>
            </p>
        </template>
    </Confirmation>
</template>

<script>
import { useAuthStore } from "@/store/auth";

export default {
    data() {
        return {
            breadcrumb: {
                icon: "account_box",
                pages: [{ name: "Account" }, { name: "Settings" }],
            },
            secs: 5,
            updating: false,
            showConfirmLoader: false,
            showConfirmation: false,
        };
    },
    watch: {
        user: {
            handler(val) {
                this.secs =val && (val.confirmation_timer || val.confirmation_timer == 0) ? val.confirmation_timer: 5;
            },
        },
    },
    computed: {
        authStore() {
            return useAuthStore();
        },
        user() {
            return this.authStore.user;
        },
    },
    mounted() {
        this.secs = this.user && this.user.confirmation_timer ? this.user.confirmation_timer : 5;
    },
    methods: {
        openConfirmationModal() {
            this.showConfirmation = !this.showConfirmation;
        },
        closeConfirmationModal() {
            this.showConfirmLoader = false;
            this.showConfirmation = false;
        },
        async updateTimer() {
            this.updating = true;
            this.showConfirmLoader = true;
            this.hideError();

            await this.$axios.patch(`/user/confirmation-timer`, {confirmation_timer: this.secs,}).then((response) => {
                    this.authStore.getUser();
                    this.$toast.success(response.data.message);
                }).catch(({ response }) => {
                    if (response !== undefined) {
                        const { status, data } = response;
                        if (status === 422) {
                            this.displayError(data);
                        } else {
                            this.$toast.error(data.message);
                        }
                    }
                }).finally(() => {
                    this.updating = false;
                    this.closeConfirmationModal();
                });
        },
    },
};
</script>
