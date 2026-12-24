import React from 'react';

/**
 * Renders legacy string errors and structured key errors without injecting HTML.
 * A caption without a URL is displayed as plain text.
 *
 * @param {{error: string|{message: string, link: {url: ?string, text: ?string}}}} props
 * @return {JSX.Element}
 */
export default function ApiKeyError({error}) {
    if (typeof error === 'string') {
        return <>{error}</>;
    }

    const {message, link} = error;
    return (
        <>
            {message}
            {link.text && (
                <>
                    <br />
                    {link.url ? <a href={link.url} target="_blank" rel="noopener noreferrer">{link.text}</a> : link.text}
                </>
            )}
        </>
    );
}
