<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Utils\Strings;

/**
 * Under which keys the records of an account that has no foreign key to it (the sent mails, the attempts) are found when the account is
 * deleted: every address it ever had and its user name, all lower case (the tables are searched with LOWER()), every key once.
 */
class AccountDeletionRule
{
    /**
     * @param iterable<string> $historyEmails the addresses the account had before
     * @return list<string> the current address first, then the others in the order given, none twice
     */
    public function emailKeys(string $currentEmail, iterable $historyEmails) : array
    {
        $keys = [];

        $all = [$currentEmail, ...$historyEmails];

        foreach ($all as $email) {
            $key = Strings::lower($email);

            if (!in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function usernameKey(string $username) : string
    {
        return Strings::lower($username);
    }
}
