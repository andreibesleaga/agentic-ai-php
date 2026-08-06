# Fixtures

Five tiny greyscale PNGs (a few hundred bytes each) plus two context notes,
generated with GD and committed so the input tree the tests scan is the same on
every machine and in CI.

They are **blank grey squares**. There is no patient data here, there never
should be, and an offline run over them produces a report that says in every
section that no model was called.

Layout — the shape the scanner expects:

```
fixtures/
├── patient_notes.txt      # root-level context: reaches the evolution prompt
├── series_1/
│   ├── context.txt        # per-series context: reaches the synthesis prompt
│   ├── test_image_1.png
│   ├── test_image_2.png
│   └── test_image_3.png
└── series_2/
    ├── test_image_1.png
    └── test_image_2.png
```

Regenerate them with the snippet in `tests/Support/Workspace.php::writePng()`.
