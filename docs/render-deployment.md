# Deploying on Render

The root `render.yaml` defines the web service, PostgreSQL database, persistent product-image disk, migrations, and initial account setup.

1. Push the repository to GitHub, then create a Blueprint in Render and select the repository.
2. Review the paid web-service, PostgreSQL, and disk resources before creating them.
3. When prompted, provide the final HTTPS `APP_URL`, four distinct account email addresses, and four passwords of at least eight characters.
4. Create the Blueprint. Render builds the Dockerfile, runs migrations before deployment, and creates the initial accounts after the first successful deployment.

The persistent disk keeps product images across deploys. Render's persistent disks require a paid web service, allow only one service instance, and prevent zero-downtime deploys. The initial account seeder runs only once; manage later accounts in the application.
