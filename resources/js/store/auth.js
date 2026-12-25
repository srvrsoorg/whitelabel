import { defineStore } from 'pinia'
import toast from '@/plugins/toast-notification'
import { setTheme } from '@/theme'

let savingTheme = false

export const useAuthStore = defineStore({
    id: 'auth',
    state: () => ({
        authenticated: false,
        access_token: null,
        login_token: null, // of the right password, for the second step
        user: null,
        is_admin: false,
        switched_from_admin: false
    }),
    actions:{
        setAuthenticated(value){
            this.authenticated = value
        },
        setAccessToken(value){
            this.access_token = value
            this.login_token = null
            this.switched_from_admin = false
        },
        setLoginToken(value){
            this.login_token = value
        },
        setUser(value){
            this.user = value
            this.useSavedTheme()
        },
        setIsAdmin(value){
            this.is_admin = value
        },
        setSwitchedFromAdmin(value){
            this.switched_from_admin = value
        },
        applySession({ token, user }){
            this.setAccessToken(token)
            this.setUser(user)
            this.setIsAdmin(user?.is_admin || false)
            this.setSwitchedFromAdmin(user?.switched_from_admin || false)
            this.setAuthenticated(true)
        },
        useSavedTheme(){
            // While a new choice is on its way, the server still answers with the old one.
            if (this.user?.theme && !savingTheme) setTheme(this.user.theme)
        },
        async saveTheme(choice){
            setTheme(choice)
            if (!this.user) return
            this.user.theme = choice
            savingTheme = true
            const { default: axios } = await import('@/plugins/axios')
            await axios.patch('/user/theme', { theme: choice }).catch(({ response }) => {
                toast.error(response?.data?.message ?? 'Something went wrong. Please try again.')
            })
            savingTheme = false
        },
        async authLogout(){
            this.authenticated = false
            this.access_token = null
            this.login_token = null
            this.user = null
            this.is_admin = false
            this.switched_from_admin = false
        },
        async getUser(){
            const { default: axios } = await import('@/plugins/axios')
            await axios.get('/me').then(({data}) => {
                this.user = data.user
                this.useSavedTheme()
            }).catch(({ response:{data} }) => {
                toast.error(data.message);
            })
        }
    },
    persist: {
        enabled: true,
        strategies:[
            {
                key:"auth",
                storage: localStorage
            },
        ]
    }
})