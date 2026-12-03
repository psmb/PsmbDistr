(function () {
    'use strict';

    // Use the React instance and components provided by the Neos inspector.
    const host = window['@Neos:HostPluginAPI'];
    const { React } = host['@vendor']();
    const { TextInput } = host['@NeosProjectPackages']().ReactUiComponents;
    const invalidUrlMessage = 'Вставьте код для вставки видео из VK Видео или ссылку на его плеер.';

    function validateVideoUrl(value) {
        if (!value) {
            return null;
        }
        try {
            const url = new URL(value);
            if (
                /^https:\/\/(?:vk\.ru|vk\.com|vkvideo\.ru)\/video_ext\.php\?/i.test(value) &&
                /^-?\d+$/.test(url.searchParams.get('oid') || '') &&
                /^\d+$/.test(url.searchParams.get('id') || '')
            ) {
                return null;
            }
        } catch (error) {
            // Invalid input is reported next to the field.
        }
        return invalidUrlMessage;
    }

    class SermonVideoUrl extends React.PureComponent {
        constructor(props) {
            super(props);
            this.state = { pasteError: false };
            this.handlePaste = this.handlePaste.bind(this);
            this.handleChange = this.handleChange.bind(this);
        }

        handlePaste(event) {
            const pastedText = event.clipboardData.getData('text/plain').trim();
            if (!pastedText) {
                return;
            }
            event.preventDefault();

            let videoUrl = pastedText;
            if (pastedText.startsWith('<')) {
                const template = document.createElement('template');
                template.innerHTML = pastedText;
                const frames = template.content.querySelectorAll('iframe');
                videoUrl = frames.length === 1 ? (frames[0].getAttribute('src') || '').trim() : '';
            }

            const pasteError = !videoUrl || Boolean(validateVideoUrl(videoUrl));
            this.setState({ pasteError });
            if (!pasteError) {
                this.props.commit(videoUrl);
            }
        }

        handleChange(text) {
            this.setState({ pasteError: false });
            this.props.commit(text.trim());
        }

        render() {
            const { id, value, onEnterKey } = this.props;
            const { pasteError } = this.state;
            return React.createElement(
                React.Fragment,
                null,
                React.createElement(TextInput, {
                    id,
                    value: value || '',
                    placeholder: 'Вставьте код видео',
                    onEnterKey,
                    onPaste: this.handlePaste,
                    onChange: this.handleChange,
                    'aria-invalid': pasteError || undefined,
                    'aria-describedby': pasteError ? id + '-paste-error' : undefined,
                }),
                pasteError
                    ? React.createElement('p', { id: id + '-paste-error', role: 'alert' }, invalidUrlMessage)
                    : null
            );
        }
    }

    host['@manifest']('Sfi.Site:SermonVideoUrl', {}, function (registry) {
        registry.get('inspector').get('editors').set('Sfi.Site/Inspector/SermonVideoUrl', {
            component: SermonVideoUrl,
        });
        registry.get('validators').set('Sfi.Site/Validation/SermonVideoUrl', validateVideoUrl);
    });
})();
