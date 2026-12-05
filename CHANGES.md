# Changes

## v0.4.6

- Notification emails now give the talk's start and end times in each speaker's own timezone,
  not in the timezone of the organiser who sent them.
- Room names, block labels, room-name overrides and the notification subject longer than 255
  characters are refused with a clear message, instead of failing with a database error.
- Restoring a backup now also checks the schedule's display settings, its daily display windows
  and the notification template, the same way the settings pages do. Values those pages would
  refuse are reset to their defaults or left out.
- Uninstalling the plugin removes every user's remembered schedule day.
- After a course reset or deleting a schedule, a logged-in user's remembered day is cleared at
  once, not only when they next log in.
- The day sent by the day selector is now checked as a plain day key on the server.
- A small automated browser test covers opening a schedule and saving the notification.

See `changelog.md` for the full development history.
