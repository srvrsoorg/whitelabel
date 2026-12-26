<template>
    <Breadcrumb :breadcrumb="breadcrumb" />
    <PageLoading v-if="loading" />
    <div class="text-2xl sm:whitespace-nowrap text-foreground font-semibold tracking-tight my-2.5">
        {{ $t("Other Settings") }}
    </div>
    <div class="panel mt-5">
        <div class="panel-head">
      <span class="icon-tile"><Icon name="link" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Links") }}</h2>
    </div>
        <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
            <div>
                <div class="space-y-1.5">
                    <div>
                        <label class="font-medium sm:text-nowrap text-sm flex items-center gap-1">
                            {{ $t("Terms Link") }}
                            <span
                                v-tooltip="$t('Add a link to your site’s Terms & Conditions. If set, it will appear on the Register page.')"
                                class="text-brand-text inline-flex cursor-pointer"
                            ><Icon name="info" :size="16" /></span>
                        </label>
                    </div>
                    <div>
                        <input
                            v-model="payload.terms_condition"
                            type="text"
                            name="terms_condition"
                            id="terms_condition"
                            class="field"
                            :placeholder="$t('Enter Terms Link')"
                        />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div>
                        <small
                            id="terms_condition_message"
                            class="text-danger error_message text-xs"
                        ></small>
                    </div>
                </div>
            </div>
            <div>
                <div class="space-y-1.5">
                    <div>
                        <label class="font-medium sm:text-nowrap text-sm flex items-center gap-1">
                            {{ $t("Privacy Policy Link") }}
                            <span
                                v-tooltip="$t('Add a link to your site’s Privacy Policy. If set, it will appear on the Register page.')"
                                class="text-brand-text inline-flex cursor-pointer"
                            ><Icon name="info" :size="16" /></span>
                        </label>
                    </div>
                    <div>
                        <input
                            v-model="payload.privacy_policy"
                            type="text"
                            name="privacy_policy"
                            id="privacy_policy"
                            class="field"
                            :placeholder="$t('Enter Privacy Policy Link')"
                        />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div>
                        <small
                            id="privacy_policy_message"
                            class="text-danger error_message text-xs"
                        ></small>
                    </div>
                </div>
            </div>
        </div>
        <div class="grid gap-x-6 gap-y-4 px-5 py-2.5 sm:grid-cols-2">
            <div>
                <div class="space-y-1.5">
                    <div>
                        <label class="font-medium sm:text-nowrap text-sm flex items-center gap-1">
                            {{ $t("Refund Policy Link") }}
                            <span
                                v-tooltip="$t('Add a link to your site’s Refund Policy. If set, it will appear on the Checkout page.')"
                                class="text-brand-text inline-flex cursor-pointer"
                            ><Icon name="info" :size="16" /></span>
                        </label>
                    </div>
                    <div>
                        <input
                            v-model="payload.refund_policy"
                            type="text"
                            name="refund_policy"
                            id="refund_policy"
                            class="field"
                            :placeholder="$t('Enter Refund Policy Link')"
                        />
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div>
                        <small
                            id="refund_policy_message"
                            class="text-danger error_message text-xs"
                        ></small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="flex flex-row-reverse">
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <Button :disabled="processing" @click="saveSettings">
            <Icon v-if="processing" name="spinner" class="animate-spin" />
                {{ processing ? $t("Please wait...") : $t("Save Settings") }}
            </Button>
        </div>
    </div>
</template>

<script>
export default {
    data(){
        return{
            breadcrumb: {
                icon: "settings",
                pages: [
                    {
                        name: "Other Settings",
                    },
                ],
            },
            payload: {
                terms_condition: '',
                privacy_policy: '',
                refund_policy: ''
            },
            loading: true,
            processing: false
        }
    },
    async mounted(){
        await this.fetchData()
        this.loading = false
    },
    methods: {
        async fetchData(){
            await this.$axios.get(`/admin/links`).then(({data}) => {
                this.payload.terms_condition = data.terms_condition
                this.payload.privacy_policy = data.privacy_policy
                this.payload.refund_policy = data.refund_policy
            }).catch(({ response }) => {
                this.$toast.error(response.data.message);
            });
        },
        async saveSettings(){
            this.processing = true
            await this.$axios.post(`/admin/links`, this.payload).then(({data}) => {
                this.$toast.success(data.message)
                this.fetchData()
            }).catch(({ response }) => {
                if(response.status === 422) {
                    this.displayError(response.data);
                }else{
                    this.$toast.error(response.data.message);
                }
            }).finally(() => {
                this.processing = false
            });
        }
    }
}
</script>
