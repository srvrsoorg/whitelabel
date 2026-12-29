import { defineStore } from 'pinia'
import toast from '@/plugins/toast-notification'
import { setTheme } from '@/theme'
import { language, rememberGuestChoice, setLanguage, t, takeGuestChoice } from '@/language'

let savingTheme = false
let savingLanguage = false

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
            this.useSavedLanguage()
        },
        useSavedTheme(){
            // While a new choice is on its way, the server still answers with the old one.
            if (this.user?.theme && !savingTheme) setTheme(this.user.theme)
        },
        async saveTheme(choice){
            setTheme(choice)
            // The user is known before the login code is checked, but nothing can be saved yet.
            if (!this.authenticated) return
            this.user.theme = choice
            savingTheme = true
            const { default: axios } = await import('@/plugins/axios')
            await axios.patch('/user/theme', { theme: choice }).catch(({ response }) => {
                toast.error(response?.data?.message ?? t('Something went wrong. Please try again.'))
            })
            savingTheme = false
        },
        useSavedLanguage(){
            // An admin in a customer's account keeps their own language.
            if (this.switched_from_admin || savingLanguage) return
            if (takeGuestChoice()) return this.saveLanguage(language.value)
            if (this.user?.language) setLanguage(this.user.language).catch(() => {})
        },
        async saveLanguage(choice){
            savingLanguage = true
            try {
                await setLanguage(choice)
                if (!this.authenticated) return rememberGuestChoice()
                if (this.switched_from_admin) return
                this.user.language = choice
                const { default: axios } = await import('@/plugins/axios')
                await axios.patch('/user/language', { language: choice })
            } catch (error) {
                toast.error(error.response?.data?.message ?? t('Something went wrong. Please try again.'))
            } finally {
                savingLanguage = false
            }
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
            return axios.get('/me').then(({data}) => {
                this.user = data.user
                this.useSavedTheme()
                this.useSavedLanguage()
                return true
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