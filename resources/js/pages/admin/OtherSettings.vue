<template>
    <Breadcrumb :breadcrumb="breadcrumb" />
    <PageLoading v-if="loading" />
    <h1 class="text-2xl font-semibold tracking-tight">{{ $t("Legal Links") }}</h1>
    <section v-if="error" class="panel mt-5 px-6 py-10 text-center">
        <p class="text-sm text-muted-fg">{{ error }}</p>
        <Button type="button" class="mt-4" @click="load">{{ $t("Try Again") }}</Button>
    </section>
    <div v-else class="panel mt-5">
        <div class="panel-head">
      <span class="icon-tile"><Icon name="link" :size="18" /></span>
      <h2 class="text-[15px] font-semibold tracking-tight">{{ $t("Links") }}</h2>
    </div>
        <div class="grid gap-x-6 gap-y-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
            <div>
                <div class="flex items-center gap-1">
                    <label for="terms_condition" class="text-sm font-medium">{{ $t("Terms Link") }}</label>
                    <InfoTip :text="$t('Add a link to your site’s Terms & Conditions. If set, it will appear on the Register page.')" />
                </div>
                <input id="terms_condition" v-model="payload.terms_condition" type="text" name="terms_condition" class="field mt-1.5" :placeholder="$t('Enter Terms Link')" />
                <small id="terms_condition_message" class="error_message text-xs text-danger"></small>
            </div>
            <div>
                <div class="flex items-center gap-1">
                    <label for="privacy_policy" class="text-sm font-medium">{{ $t("Privacy Policy Link") }}</label>
                    <InfoTip :text="$t('Add a link to your site’s Privacy Policy. If set, it will appear on the Register page.')" />
                </div>
                <input id="privacy_policy" v-model="payload.privacy_policy" type="text" name="privacy_policy" class="field mt-1.5" :placeholder="$t('Enter Privacy Policy Link')" />
                <small id="privacy_policy_message" class="error_message text-xs text-danger"></small>
            </div>
            <div>
                <div class="flex items-center gap-1">
                    <label for="refund_policy" class="text-sm font-medium">{{ $t("Refund Policy Link") }}</label>
                    <InfoTip :text="$t('Add a link to your site’s Refund Policy. If set, it will appear on the Checkout page.')" />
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
                        name: "Settings",
                    },
                    {
                        name: "Legal Links",
                    },
                ],
            },
            payload: {
                terms_condition: '',
                privacy_policy: '',
                refund_policy: ''
            },
            loading: true,
            error: "",
            processing: false
        }
    },
    mounted(){
        this.load()
    },
    methods: {
        // Without the saved links there is no form: saving it would empty them.
        async load(){
            this.loading = true
            this.error = ""
            await this.fetchData().catch(({ response }) => {
                this.error = response.data?.message || this.$t("Something went wrong. Please try again.")
            })
            this.loading = false
        },
        async fetchData(){
            await this.$axios.get(`/admin/links`).then(({data}) => {
                this.payload.terms_condition = data.terms_condition
                this.payload.privacy_policy = data.privacy_policy
                this.payload.refund_policy = data.refund_policy
            });
        },
        async saveSettings(){
            this.processing = true
            await this.$axios.post(`/admin/links`, this.payload).then(({data}) => {
                this.$toast.success(data.message)
                this.fetchData().catch(({ response }) => this.$toast.error(response.data.message))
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
