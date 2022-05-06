import moment from 'moment';

export default class Datetime {
    constructor(datetime) {
        this.datetime = datetime;
    }

    format() {
        const now = new moment();
        const dt = new moment(this.datetime);

        if (now.year() !== dt.year()) {
            return dt.format('DD MMM YYYY');
        }

        if (now.date() !== dt.date() || now.month() !== dt.month()) {
            return dt.format('DD MMM');
        }

        return dt.format('HH:mm');
    }
}