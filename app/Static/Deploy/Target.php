<?php

namespace App\Static\Deploy;

/**
 * Somewhere the static site is published: an FTP server, an S3 bucket,
 * Netlify. Targets only send what changed since the last time.
 */
interface Target
{
    /**
     * Sends the build. $progress is called with each path as it is sent.
     *
     * @param  callable(string): void|null  $progress
     *
     * @throws DeployException
     */
    public function deploy(LocalFiles $files, bool $everything = false, ?callable $progress = null): DeployResult;

    /**
     * Connects and checks access, without changing anything that matters.
     * Returns a line for the owner, such as where the files will go.
     *
     * @throws DeployException
     */
    public function check(): string;
}
