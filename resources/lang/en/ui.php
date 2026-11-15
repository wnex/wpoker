<?php

/*
|--------------------------------------------------------------------------
| Тексты интерфейса
|--------------------------------------------------------------------------
| Все строки, которые видит пользователь. Второй язык — resources/lang/ru/ui.php.
| Ключи одинаковые, значения переводятся.
*/

return [
    'nav' => [
        'home'    => 'Home',
        'news'    => 'News',
        'about'   => 'About',
        'current' => '(current)',
    ],

    'theme' => [
        'toggle' => 'Toggle theme',
        'light'  => 'Light',
        'dark'   => 'Dark',
        'auto'   => 'Auto',
    ],

    'language' => [
        'label' => 'Language',
        'en'    => 'English',
        'ru'    => 'Русский',
    ],

    'home' => [
        'your_rooms'      => 'Your rooms',
        'room_name'       => 'Enter the name of the new room',
        'create_room'     => 'Create room',
        'recaptcha'       => 'This site is protected by reCAPTCHA and the Google',
        'privacy'         => 'Privacy Policy',
        'terms'           => 'Terms of Service',
        'and'             => 'and',
        'apply'           => 'apply.',
        'set'             => 'Set:',
        'default_set'     => 'Default',
        'updated_at'      => 'Updated at',
        'your_name'       => 'Your name',
        'name_placeholder'=> 'Enter your name',
        'save'            => 'Save',
        'secret_uuid'     => 'Your secret UUID',
        'copy'            => 'Copy',
        'uuid_help_1'     => 'This is your unique user ID. Your rooms are tied to it and your owner rights are determined by it.',
        'uuid_help_2'     => 'You can copy and paste it on your other devices so you can access your rooms from all your devices.',
        'uuid_help_3'     => 'Do not share this code with other people.',
        'visit_history'   => 'Visit history',
        'set_password'    => 'Set password',
        'clone_room'      => 'Clone the room',
        'delete_room'     => 'Delete the room',
    ],

    'room' => [
        'name_placeholder' => 'Enter room name',
        'edit_name'        => "Edit room's name",
        'set_password'     => 'Set password',
        'share'            => 'Share QR Code',
        'close'            => 'Close',
        'start_vote'       => 'Start vote',
        'reset'            => 'Reset',
        'skip'             => 'Skip',
        'revote'           => 'Revote',
        'current_task'     => 'Current task',
    ],

    'tasks' => [
        'title'             => 'Tasks',
        'completed'         => 'Completed tasks/Number of tasks',
        'points'            => 'Amount story points',
        'add_placeholder'   => 'Enter text new task',
        'edit_placeholder'  => 'Enter text',
        'sort'              => 'Sort',
        'edit'              => 'Edit',
        'delete'            => 'Delete',
        'story_points'      => 'Story points',
        'add'               => 'Add task',
    ],

    'form' => [
        'preview'  => 'Preview',
        'edit'     => 'Edit',
        'once'     => 'Once',
        'multi'    => 'Multi',
        'markdown' => 'Markdown supported',
    ],

    'chat' => [
        'title'       => 'Chat',
        'history'     => 'History',
        'placeholder' => 'Enter your message',
        'send'        => 'Send',
        'hide_all'    => 'Hide all',
    ],

    'users' => [
        'title'            => 'Users',
        'average'          => 'Average',
        'owner'            => 'Owner',
        'spectator'        => 'Spectator',
        'spectator_mode'   => 'Spectator mode',
        'change_name'      => 'Change name',
        'kick'             => 'Kick from room',
        'transfer'         => 'Transfer the room',
        'no_name'          => '[No name]',
        'name_placeholder' => 'Enter your name',
        'save'             => 'Save',
        'online'           => 'Online :count users',
    ],

    'cards' => [
        'edit_set'    => 'Edit card set',
        'save_set'    => 'Save card set',
        'delete_card' => 'Delete card',
        'new'         => 'New',
    ],

    'cardsets' => [
        'default'      => 'Default',
        'alternative'  => 'Alternative',
        'fibonacci'    => 'Fibonacci Sequence',
        'numerical'    => 'Numerical Sequence',
        'yes_no'       => 'Yes/No',
        'custom'       => 'Custom',
    ],

    'news' => [
        'title'      => 'News',
        'created_at' => 'Created at',
    ],

    'errors' => [
        'empty_name'  => 'Empty name.',
        'empty_uid'   => 'Empty UID.',
        'invalid_uid' => 'Not a valid UID.',
    ],

    'confirm' => [
        'delete_room'   => 'Delete room?',
        'delete_card'   => 'Delete this card?',
        'remove_task'   => 'Remove task?',
        'kick_user'     => 'Kick out this user?',
        'transfer_room' => 'Transfer the room other user?',
        'skip_task'     => 'Skip the current task?',
        'rebind'        => 'Are you confident? All your current data will be rebound to the new UID.',
        'min_cards'     => 'Minimum number of cards in a set 2.',
    ],

    'prompts' => [
        'new_room_name'      => 'Enter the new room name',
        'room_password'      => 'Enter the password for the room. Empty password will unlock the room.',
        'room_password_named'=> 'Enter the password for the room ":name"',
        'uid'                => 'Enter UID',
    ],

    'about' => [
        'content' => <<<'MD'
### wPoker: Online Scrum Task Estimation Application

wPoker is online application designed for conducting scrum task estimation sessions and enhancing team collaboration. The app is available on various platforms, including mobile devices (phones) and personal computers.

#### Key Features:

1. **Room Creation and Management**
   - Create a dedicated room for your team.
   - Set a password to control access to your room.
   - Transfer ownership of the room to another user.

2. **Task Estimation**
   - Add and edit task lists.
   - Use standard card sets or create your own custom sets.

3. **Scrum Estimations**
   - Conduct online task estimation sessions with your team in real-time.
   - Utilize an internal chat for discussions and comments during the session.

4. **User Control**
   - Add users as observers who can watch the estimation process but cannot vote.
   - Remove inactive or unproductive participants from the room.

5. **Data Storage**
   - Information about rooms, tasks, and user connections is stored on our secure server.
   - Personal user data (such as name) is stored only during the session.

#### Features:

- **Multi-platform Support:** The application is available for both mobile devices and computers.
- **Flexibility:** Use standard card sets or create your own custom sets tailored to your needs.
- **Alternative Estimation:** Conduct estimations without a task list if your tasks are managed elsewhere.

#### Conclusion

With wPoker, your team will work more efficiently and productively. Start now!
MD,
    ],
];
