# M11.4C centralized foundation implementation

The review branch starts at `e5f3b45b030e1c4f179f06696527939bbfa5186d` in the sibling `m11-4c-shared-ui-foundation` worktree. The isolated UI-01 slice adds the shared document and registry. The shared table radius change is the bounded UI-02 slice. The Patient dashboard is the P-01 representative. Doctor D-01, Administrator A-01/A-02 and Receptionist R-01 require separate exact-file owner approval.

PHP and Chrome use the existing Patient regression fixture, which copies application source, excludes environment files, isolates sessions and points Supabase requests at a loopback mock. The fixture is not a populated disposable Supabase database. The established Patient and Receptionist worktrees and hosted runtime were left untouched.
