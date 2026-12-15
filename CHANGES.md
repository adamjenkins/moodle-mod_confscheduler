# Changes

## v0.4.8

- Schedule-change notification emails now show the template's formatting. They showed the
  template's HTML tags, such as `<p>` and `<div>`, as text, the default template included.
  A plain-text template is still sent as plain text.
- A Markdown or Moodle-format notification template is cleaned before it is sent, so a talk
  title cannot add a harmful link to the message.
- Restoring an activity keeps the format of its notification template; it was always restored
  as HTML.
- The last column of the pending-notifications list is headed "Last changed" instead of "Day".

See `changelog.md` for the full development history.
