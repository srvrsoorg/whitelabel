<template>
  <component :is="icon" :size="size" :stroke-width="2" aria-hidden="true" class="flex-shrink-0" />
</template>

<script>
import {
  ArrowDown, ArrowLeft, ArrowUp, BadgeCheck, Ban, BanknoteArrowDown, Bell, BellRing, CalendarCheck, CalendarClock, CalendarDays,
  Check, ChevronDown, ChevronLeft, ChevronRight, CircleAlert, CircleCheck, CircleDollarSign, CircleHelp, CircleUser,
  Circle, CircleDot, CircleX, Clock, CloudCheck, CloudDownload, CloudUpload, Copy, Cpu, CreditCard, Database, Dices, Download, Eye,
  EyeOff, FileText, Funnel, FunnelX, Gauge, Globe, HardDrive, History, Info, Languages, LayoutDashboard, LifeBuoy, Link2,
  LoaderCircle, Lock, LogOut, Mail, MapPin, MemoryStick, Menu, MonitorSmartphone, Moon, Package, PanelLeft, Paperclip,
  Percent, Plug, Plus, Power, Printer, ReceiptText, RefreshCw, Rocket, RotateCcw, Search, Send, Server, ServerCog,
  Settings, Settings2, Shield, ShieldCheck, SlidersHorizontal, SquarePen, Sun, Tag, Ticket, Trash2, TriangleAlert,
  Undo2, Upload, User, UserCheck, UserCog, UserX, Users, UsersRound, Wallet, Webhook, X, Zap,
} from "@lucide/vue";

const ICONS = {
  account: CircleUser, "account-settings": UserCog, back: ArrowLeft, billing: ReceiptText, calendar: CalendarClock,
  check: Check, "chevron-down": ChevronDown, "chevron-left": ChevronLeft, "chevron-right": ChevronRight, close: X,
  copy: Copy, cpu: Cpu, dashboard: LayoutDashboard, delete: Trash2, disk: HardDrive, installing: Download, language: Languages,
  logout: LogOut, memory: MemoryStick, menu: Menu, moon: Moon, panel: Gauge, "panel-left": PanelLeft, plus: Plus, reconnect: Plug,
  refresh: RefreshCw, reminder: BellRing, search: Search, server: Server, shield: Shield, spinner: LoaderCircle,
  sun: Sun, support: LifeBuoy, system: MonitorSmartphone, view: Eye, wallet: Wallet, warning: TriangleAlert,
  // Names the pages and the menu lists already use.
  account_balance_wallet: Wallet, account_box: CircleUser, account_circle: CircleUser, add: Plus,
  attach_money: CircleDollarSign, attachment: Paperclip, autorenew: RefreshCw, block: Ban, bolt: Zap,
  cached: RotateCcw, calendar_month: CalendarDays, cancel: CircleX, casino: Dices, check_circle: CircleCheck,
  cloud_done: CloudCheck, cloud_download: CloudDownload, cloud_upload: CloudUpload, confirmation_number: LifeBuoy,
  content_copy: Copy, contract: FileText, credit_card: CreditCard, currency_exchange: Undo2, database: Database,
  date_range: CalendarDays, deployed_code: Package, dns: Server, download: Download, draft_orders: ReceiptText,
  edit_square: SquarePen, error: CircleAlert, event: CalendarDays, event_available: CalendarCheck,
  event_note: FileText, event_repeat: CalendarClock, filter_alt: Funnel, filter_alt_off: FunnelX,
  grid_view: LayoutDashboard, groups: UsersRound, history: History, how_to_reg: UserCheck, info: Info,
  integration_instructions: Settings2, keyboard_arrow_down: ChevronDown, keyboard_backspace: ArrowLeft,
  lab_profile: ReceiptText, link: Link2, link_off: Plug, local_activity: Ticket, location_on: MapPin, lock: Lock,
  loyalty: Tag, mail: Mail, manufacturing: SlidersHorizontal, note: FileText, person: User, person_off: UserX,
  prescriptions: Percent, print: Printer, progress_activity: LoaderCircle, readiness_score: Gauge,
  request_quote: Wallet, restart_alt: Power, rocket_launch: Rocket, rule_settings: Plug, schedule: Clock,
  sd_card: HardDrive, send: Send, settings: Settings, settings_applications: Globe, settings_b_roll: ServerCog,
  settop_component: Server, shoppingmode: Tag, subheader: CircleHelp, switch_account: Users, universal_currency: BanknoteArrowDown,
  upload: Upload, verified_user: ShieldCheck, visibility: Eye, visibility_off: EyeOff, webhook: Webhook,
  arrow_downward: ArrowDown, arrow_upward: ArrowUp, arrow_outward: Send, help: CircleHelp,
  radio_button_checked: CircleDot, radio_button_unchecked: Circle, task_alt: CircleCheck,
  notifications: Bell, verified: BadgeCheck,
};

export default {
  name: "Icon",
  props: {
    name: { type: String, required: true },
    size: { type: [Number, String], default: 16 },
  },
  computed: {
    icon() {
      return ICONS[this.name] ?? CircleHelp;
    },
  },
};
</script>
