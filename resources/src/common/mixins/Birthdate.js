export default {
    computed: {
        months() {
            return {
                1: 'January',
                2: 'February',
                3: 'March',
                4: 'April',
                5: 'May',
                6: 'Juny',
                7: 'July',
                8: 'August',
                9: 'September',
                10: 'October',
                11: 'November',
                12: 'December',
            };
        },
        fromYear() {
            return 1900;
        },
    },
    methods: {
        daysInMonthCount(month, year) {
            return new Date(year, month, 0).getDate();
        },
        daysInMonth(month, year) {
            const count = this.daysInMonthCount(month, year);
            
            let days = [];
            for (let i = 1; i <= count; i++) {
                days.push(i);
            }

            return days;
        },
        years(from = false) {
            const currentYear = new Date().getFullYear();
            const fromYear = from !== false ? from : this.fromYear;
            let years = [];
            for (let i = fromYear; i <= currentYear; i++) {
                years.push(i);
            }

            return years;
        },
        findMonthNumber(month) {
            return Object.keys(this.months).find(index => this.months[index] === month);
        },
    },
};