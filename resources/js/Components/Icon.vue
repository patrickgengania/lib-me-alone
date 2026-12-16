<script setup>
import {
    ArrowDown, ArrowLeft, ArrowRight, ArrowUpRight, Bell, Book, BookOpen, Bookmark, CalendarDays,
    Check, ChevronDown, ChevronLeft, ChevronRight, CircleAlert, ClipboardList, Clock3,
    Eye, EyeOff, Feather, FolderOpen, Globe, Heart, History, Hourglass, LayoutDashboard, LibraryBig, LogOut, Menu,
    Moon, Plus, Printer, Quote, Search, Settings, Star, Sun, Users, X,
} from 'lucide-vue-next';

defineProps({ name: { type: String, required: true }, size: { type: Number, default: 19 } });

const icons = {
    down: ArrowDown, left: ArrowLeft, arrow: ArrowRight, external: ArrowUpRight, book: Book,
    reading: BookOpen, bookmark: Bookmark, calendar: CalendarDays, check: Check,
    chevron: ChevronDown, previous: ChevronLeft, next: ChevronRight, warning: CircleAlert,
    clipboard: ClipboardList, clock: Clock3, eye: Eye, hidden: EyeOff, folder: FolderOpen,
    history: History, dashboard: LayoutDashboard, library: LibraryBig, logout: LogOut,
    menu: Menu, plus: Plus, search: Search, settings: Settings, users: Users, close: X,
    globe: Globe, hourglass: Hourglass, printer: Printer, quote: Quote, star: Star,
    quill: Feather, bell: Bell, heart: Heart,
    moon: Moon, sun: Sun,
};
</script>

<template>
    <component :is="icons[name]" :size="size" :stroke-width="1.8" aria-hidden="true" class="shrink-0" />
</template>
