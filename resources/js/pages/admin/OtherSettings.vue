<template>
    <Breadcrumb :breadcrumb="breadcrumb" />
    <PageLoading v-if="loading" />
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Other Settings") }}</h1>
    <div class="panel mt-5">
        <div class="panel-head">
      <span class="icon-tile"><Icon name="link" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Links") }}</h2>
    </div>
        <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
            <div>
                <div class="flex items-center gap-1">
                    <label for="terms_condition" class="text-sm font-medium">{{ $t("Terms Link") }}</label>
                    <span v-tooltip="$t('Add a link to your site’s Terms & Conditions. If set, it will appear on the Register page.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
                </div>
                <input id="terms_condition" v-model="payload.terms_condition" type="text" name="terms_condition" class="field mt-1.5" :placeholder="$t('Enter Terms Link')" />
                <small id="terms_condition_message" class="error_message text-xs text-danger"></small>
            </div>
            <div>
                <div class="flex items-center gap-1">
                    <label for="privacy_policy" class="text-sm font-medium">{{ $t("Privacy Policy Link") }}</label>
                    <span v-tooltip="$t('Add a link to your site’s Privacy Policy. If set, it will appear on the Register page.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
                </div>
                <input id="privacy_policy" v-model="payload.privacy_policy" type="text" name="privacy_policy" class="field mt-1.5" :placeholder="$t('Enter Privacy Policy Link')" />
                <small id="privacy_policy_message" class="error_message text-xs text-danger"></small>
            </div>
            <div>
                <div class="flex items-center gap-1">
                    <label for="refund_policy" class="text-sm font-medium">{{ $t("Refund Policy Link") }}</label>
                    <span v-tooltip="$t('Add a link to your site’s Refund Policy. If set, it will appear on the Checkout page.')" class="inline-flex cursor-pointer text-muted-fg hover:text-foreground"><Icon name="info" :size="14" /></span>
                </div>
                <input id="refund_policy" v-model="payload.refund_policy" type="text" name="refund_policy" class="field mt-1.5" :placeholder="$t('Enter Refund Policy Link')" />
                <small id="refund_policy_message" class="error_message text-xs text-danger"></small>
            </div>
        </div>
        <div class="panel-foot">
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
