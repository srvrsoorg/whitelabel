<template>
  <GuestCard>
    <div role="status" class="py-6 text-center">
      <span class="icon-tile mx-auto h-12 w-12"><Icon name="spinner" :size="24" class="animate-spin" /></span>
      <h1 class="mt-5 text-xl font-semibold tracking-tight">{{ $t("Checking your payment") }}</h1>
      <p class="mt-2 text-sm text-muted-fg">{{ $t("Please wait while we verify the transaction and update your account. This may take a few seconds.") }}</p>
    </div>
  </GuestCard>
</template>

<script>
import { useAuthStore } from '@/store/auth'
import { mapActions, mapState } from 'pinia'
export default {
    data(){
        return{
            transaction: null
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
            await this.$axios.get(`/user/transactions/${this.$route.params.key}`)
                .then(({ data }) => {
                    this.transaction = data.transaction
                    this.verifyPayment()
                }).catch(({ response: { data } }) => {
                    this.$toast.error(data.message)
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
