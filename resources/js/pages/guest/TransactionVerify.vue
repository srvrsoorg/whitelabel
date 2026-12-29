<template>
  <GuestCard v-if="error" role="alert" icon="warning" :title="$t('Your payment could not be loaded')" :text="error">
    <Button type="button" class="mt-6 w-full" @click="getTransaction()">{{ $t("Try Again") }}</Button>
    <router-link :to="{ name: 'transactions' }" class="btn btn-neutral mt-3 w-full">{{ $t("Go to Transactions") }}</router-link>
  </GuestCard>
  <GuestCard
    v-else
    role="status"
    icon="spinner"
    :title="$t('Checking your payment')"
    :text="$t('Please wait while we verify the transaction and update your account. This may take a few seconds.')"
  />
</template>

<script>
import { useAuthStore } from '@/store/auth'
import { mapActions, mapState } from 'pinia'
export default {
    data(){
        return{
            transaction: null,
            error: null
        }
    },
    computed: {
        ...mapState(useAuthStore, ['authenticated'])
    },
    mounted(){
        this.getTransaction()
    },
    methods:{
        ...mapActions(useAuthStore, ['getUser']),
        async getTransaction() {
            this.error = null
            await this.$axios.get(`/user/transactions/${this.$route.params.key}`)
                .then(({ data }) => {
                    this.transaction = data.transaction
                    this.verifyPayment()
                }).catch(({ response: { status, data } }) => {
                    // These two already open another page.
                    if (status === 401 || status === 403) {
                        this.$toast.error(data.message)
                    } else {
                        this.error = data.message || this.$t('Something went wrong. Please try again.')
                    }
                })
        },
        async verifyPayment(){
            var params = null
            if(this.transaction.payment_gateway === 'Paypal'){
                params = {
                    payer_id: this.$route.query.PayerID,
                    token: this.$route.query.token
                }
            }else if(this.transaction.payment_gateway === 'Stripe'){
                params = {
                    session_id: this.$route.query.session_id
                }
            }else if(this.transaction.payment_gateway === 'LemonSqueezy'){
                params = {
                    identifier: this.$route.query.identifier ?? null
                }
            }

            var redirectUrl = null
            if(this.authenticated){
                redirectUrl = {
                    name:"transactions"
                }
            }else{
                redirectUrl = {
                    name:"login"
                }
            }
            await this.$axios.post(`/user/transactions/verify/${this.$route.params.key}`,params).then(response => {
                this.$toast.success(response.data.message)
                this.getUser()
            }).catch(error => {
                this.$toast.error(error.response.data.message)
            }).finally(()=>{
                setTimeout(() => {
                    this.$router.push(redirectUrl)
                }, 3000)
            })
        }
    }
}
</script>
