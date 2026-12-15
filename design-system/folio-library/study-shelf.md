# Library bookshelf

The supplied design reference uses a dark green mantel, a four-tier mahogany bookshelf, and an antique gold book inspector. This page applies those patterns to the Lib Me Alone catalog.

| Role | Color |
| --- | --- |
| Workspace | #1C1512 |
| Paneled mantel | #162A20 |
| Wooden shelves | #4A2012 and #2D1109 |
| Primary text | #F4EFE6 |
| Secondary text | #A89B8C |
| Border and active accents | #C5A059 |
| Notes inset | #241C18 |

Use an editorial serif for the Library title and selected book title, and the application sans-serif for controls. Show eight slots per shelf on wide screens. Reflow to fewer columns on phones, with a direct link to the selected inspector. Render each cover as a selectable button and keep its status visible, with an accessible name that includes the book title. The status badge describes inventory or the user's reading status.

Supply live totals from the same filtered query as the shelf. Keep search and filter state across pages. Use a native dropdown for quick selection and a native dialog for reading notes.

Keep the brand, quick links, session status, and authentication controls in the top bar above the mantel. On fine-pointer devices, the floating cover opens along its spine while the button stays in place for a stable hit area. Keep the resting cover and its selection indicator visible when motion is reduced or hover is unavailable.

Use the shared mantel for the authentication page. Confirm logout only after the server closes the session. Authenticate and handle validation independently of visual transitions, including when reduced motion is enabled.
