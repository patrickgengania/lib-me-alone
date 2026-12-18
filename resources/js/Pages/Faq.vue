<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';

const page = usePage();
const member = computed(() => page.props.auth?.user?.role === 'user');
const topics = [
    {
        title: 'Borrowing and reservations',
        questions: [
            {
                question: 'How do I borrow a book?',
                answer: 'Sign in as a member, find an available book, and choose Request to borrow. Library staff will review your request. Once it is approved, collect the book at the library desk. A pending request does not reserve a copy.',
                link: ['/user/books', 'Browse the catalog', true],
            },
            {
                question: 'How do I reserve an unavailable book?',
                answer: 'Open the book’s details and choose Reserve book to join the waitlist. My Reservations shows your queue position and lets you cancel. When a copy is ready, you’ll get an in-app notification. Check My Reservations for the pickup deadline.',
                link: ['/user/reservations', 'My Reservations', true],
            },
            {
                question: 'Where can I see my due date or renew a loan?',
                answer: 'Open My Borrowed Books to see each due date. Use Renew loan when your loan is eligible. Library rules set the renewal limit, and an active hold on the title can prevent renewal.',
                link: ['/user/borrowings', 'My Borrowed Books', true],
            },
            {
                question: 'Can I return a book early?',
                answer: 'Yes. Choose Return Book on your dashboard or in My Borrowed Books, then bring it to the library desk. The loan stays active until staff check in the physical copy.',
                link: ['/user/dashboard', 'Member dashboard', true],
            },
        ],
    },
    {
        title: 'Fines and reading',
        questions: [
            {
                question: 'How do fines and receipts work?',
                answer: 'An overdue fine starts the day after the due date and stops growing once staff check in the book. Pay at the library desk. Fines and receipts shows your outstanding balance and printable receipts for recorded payments.',
                link: ['/user/fines', 'Fines and receipts', true],
            },
            {
                question: 'How do books move between reading shelves?',
                answer: 'An approved loan moves the book to Currently Reading. When staff confirm the return, it moves to Done Reading. You can also edit your reading status and review yourself.',
                link: ['/reading-room', 'Reading Room', true],
            },
            {
                question: 'Where can I read free eBooks?',
                answer: 'Open Trending Free or Kids’ Books, choose a title, then select Read for free to open the full text on Project Gutenberg.',
                link: ['/ebooks', 'Browse free eBooks', false],
            },
        ],
    },
    {
        title: 'Your account',
        questions: [
            {
                question: 'How do I reset my password?',
                answer: 'Choose Forgot password? on the sign-in page and enter the email address associated with your account.',
            },
        ],
    },
];
</script>

<template>
    <AppShell title="FAQ">
        <PageTitle title="FAQ" />
        <div class="grid max-w-3xl gap-6">
            <section v-for="topic in topics" :key="topic.title">
                <h2 class="section-title mb-2">{{ topic.title }}</h2>
                <div class="panel divide-y divide-line">
                    <details v-for="entry in topic.questions" :key="entry.question" class="group">
                        <summary class="flex min-h-11 items-center justify-between gap-3 rounded-md px-4 py-3 font-semibold hover:bg-accent-panel">
                            {{ entry.question }}
                            <Icon name="chevron" :size="18" class="text-gold group-open:rotate-180" />
                        </summary>
                        <div class="px-4 pt-1 pb-3 text-sm leading-relaxed text-muted">
                            <p>{{ entry.answer }}</p>
                            <Link v-if="entry.link && (!entry.link[2] || member)" :href="entry.link[0]" class="record-link pl-0">{{ entry.link[1] }}</Link>
                        </div>
                    </details>
                </div>
            </section>
        </div>
    </AppShell>
</template>
