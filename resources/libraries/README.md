# Bundled front-end libraries

The platform ships the browser files it needs, so an installation requires
no npm-asset packages and no extra Composer repositories. The publishers in
`src/Core/Publishers` copy them to `public/assets/vendor` (`php spark publish`).
Nothing is loaded from a CDN.

Written by `bin/update-vendor-assets` (maintainers only): it downloads each
npm tarball, checks its sha512 integrity and copies the files below. Do not edit
the files by hand.

| Folder | Library | Version | Licence | Files | Source (integrity) |
|---|---|---|---|---|---|
| `htmx` | htmx | 2.0.11 | 0BSD | `htmx.min.js` | https://registry.npmjs.org/htmx.org/-/htmx.org-2.0.11.tgz (`sha512-Thx/WtpeOQqSrqBCw/A1cwGJGg4UrVa3+sW0GmrM3p4gJgO89ecH4qtbnyzDDWFvBTqjnIMCgELTNt636dtamA==`) |
| `alpinejs` | Alpine.js, CSP build | 3.17.5 | MIT | `cdn.min.js` | https://registry.npmjs.org/@alpinejs/csp/-/csp-3.17.5.tgz (`sha512-7e5lYgzJJL2eZ7esnx+E7wtxws+VDs9em9ztttZ+AQAYEng2bABHFp2SUga0wt84RyfL7hc6B+S/RGglXsPf6w==`) |
| `alpinejs-sort` | Alpine.js sort plugin | 3.17.5 | MIT | `cdn.min.js` | https://registry.npmjs.org/@alpinejs/sort/-/sort-3.17.5.tgz (`sha512-YwfNQ5fWTNwab2cEV9fvw5OSYz0bq6HvYVgi3dqIDIr8qw6/T0CqxKcA/K6owgYEuROaEqkJaUaoajEdL2tZKg==`) |
| `tabler` | Tabler | 1.7.5 | MIT | the admin's CSS and JS, country flags, payment logos | https://registry.npmjs.org/@tabler/core/-/core-1.7.5.tgz (`sha512-lqR2kfrxvH6q0fESm4ABJk3lhUJGQ/tBtiNi4oSCvDgMNljStTLpY38F+e5EtaUqufpbZq8MIxN94QK8cTApAA==`) |
| `tabler-icons` | Tabler Icons, outline | 3.52.0 | MIT | the icons the platform uses (`icons.txt`) | https://registry.npmjs.org/@tabler/icons/-/icons-3.52.0.tgz (`sha512-dldKlJNfO/gZnGLcIY0X2EFFKIMGwL/rEvTqglvBgAPFiwj9pZOCN5V3Sf0Gyjq6foX4VQmLdOmsS4w5FdWKAw==`) |
| `inter` | Inter, variable (Fontsource) | 5.3.1 | OFL-1.1 | latin and latin-ext subsets | https://registry.npmjs.org/@fontsource-variable/inter/-/inter-5.3.1.tgz (`sha512-McJ04rv2/XRd98ijTMKdCTKTDn3DLEiKQ3ZwZ2/DZ+SZPLDVyBkmECYEOV322SwIljiiUzis+IZ6NxZ7+bUPQQ==`) |

Each folder holds the library's licence. The full Tabler Icons set (about
5,500 icons) is not shipped; an installation that wants any icon of the set
requires `npm-asset/tabler-icons` (see the building-a-shop guide), and the
publisher then copies the full set instead of this subset.
