# Users and sign-in

Everyone who edits should have their own login. Then you can see who changed what, and take one person’s access away without disturbing the others.

## Roles

| | Contributor | Editor | Administrator |
| --- | --- | --- | --- |
| Change texts, pictures and pages | Yes | Yes | Yes |
| Publish | No, sends to Review | Yes | Yes |
| Delete pages | No | Yes | Yes |
| Read form messages | No | Yes | Yes |
| Approve an assistant | No | Yes | Yes |
| Users, settings, backups, updates | No | No | Yes |

Most people need **Editor**. Choose **Contributor** for someone whose work you want to check first.

## Invite someone

1. Open **Users** and click **Invite someone**.
2. Enter a user name and an email address, and choose a role.
3. Click **Send invite**.

They get a link to choose their own password. It works once, for 48 hours. If email isn’t set up yet, Lou shows you the link so you can pass it on.

## Two-step login

With it, people type a code from an app on their phone after their password. A stolen password is then not enough.

- **For yourself:** **Profile → Set up two-step login**. Keep the recovery codes somewhere safe.
- **For everyone:** tick **Require two-step login for everyone** under **Settings → Security**. You need it on your own account first.

## Someone forgot their password or lost their phone

- **Password:** they click **Forgot your password?** on the login page. You can also open the person under **Users** and choose **Send a password reset link**.
- **Phone:** they use one of their recovery codes, or you choose **Reset two-step login** on their page.

## Someone leaves

Open the person under **Users** and remove them. They are signed out at once, and assistants they approved are disconnected. If a laptop is lost but the person stays, use **Sign out everywhere**.

<details><summary>From the command line</summary>

```sh
php lou user list
php lou user invite NAME --email=anna@example.com --role=editor   # prints the link
php lou user add NAME --role=admin                                # asks for a password
php lou user 2fa-reset NAME
php lou user signout NAME
php lou user remove NAME
```

</details>
