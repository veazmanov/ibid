# Demo conversations

The landing page shows one of these at random on each visit. Each file is one exchange:

- `reading`: the reading's slug; `author`: shown under each quotation.
- `messages`: in order. `from` is `student` or `ibid`. An Ibid message may have a `label` (such as "Question 3" or "Right"), a `verdict` (`right`, `partly` or `wrong`, which colours it like quiz feedback) and `citations` (`quote`, `highlight`, `page`).

Quotations must be the author's own words: `php artisan ibid:check-quotes` checks them against the transcriptions.
