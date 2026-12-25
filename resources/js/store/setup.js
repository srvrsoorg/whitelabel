import { defineStore } from 'pinia'
import axios from '@/plugins/axios'

export const useSetupStore = defineStore({
    id: 'setup',
    state: () => ({
        setupComplete: false,
        smtpComplete: false
    }),
    actions: {
        // False when there was no answer, so nobody is sent to "not ready yet" by mistake.
        async getSetupStatus(){
            return axios.get('/installation-steps').then(({data}) => {
                this.setupComplete = data.site_setting
                this.smtpComplete = data.smtp
                return true
            }).catch(() => false)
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
