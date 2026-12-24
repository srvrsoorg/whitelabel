import { defineStore } from 'pinia'
import axios from '@/plugins/axios'

export const useSetupStore = defineStore({
    id: 'setup',
    state: () => ({
        setupComplete: false,
        smtpComplete: false
    }),
    actions: {
        async getSetupStatus(){
            await axios.get('/installation-steps').then(({data}) => {
                this.setupComplete = data.site_setting
                this.smtpComplete = data.smtp
            }).catch(() => {})
        },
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
