# /etc/profile.d/zz-tptrace.sh - lab traceability (installed by Moodle, local_proxmoxvm).
# tptrace-version: 1
#
# Every interactive bash shell (SSH, console, sudo -i, sudo su...) gets:
#  - a timestamped history (HISTTIMEFORMAT) written after each command;
#  - a copy of each command in the system journal, tag "tptrace":
#      journalctl -t tptrace
# Also sourced from /etc/bash.bashrc, for the shells that skip /etc/profile.

[ -n "${BASH_VERSION:-}" ] || return 0
case $- in *i*) ;; *) return 0 ;; esac
[ -n "${__TPTRACE_ON:-}" ] && return 0
__TPTRACE_ON=1
__TPTRACE_USER=$(id -un 2>/dev/null)
__TPTRACE_TTY=$(tty 2>/dev/null) || __TPTRACE_TTY=none
__TPTRACE_TTY=${__TPTRACE_TTY// /_}
__TPTRACE_LAST=
__TPTRACE_PRIMED=

__tptrace_hook() {
    # ~/.bashrc may lower these after this file: set them again at each prompt.
    HISTTIMEFORMAT='%F %T '
    HISTSIZE=100000
    HISTFILESIZE=100000
    HISTCONTROL=
    shopt -s histappend
    builtin history -a
    local line
    line=$(HISTTIMEFORMAT='' builtin history 1)
    if [[ $line =~ ^[[:space:]]*([0-9]+)[*]?[[:space:]]+(.*)$ ]]; then
        # First prompt: the last entry comes from the history file, it was
        # not typed in this shell. Same number as last prompt: nothing new.
        if [ -z "$__TPTRACE_PRIMED" ] || [ "${BASH_REMATCH[1]}" = "$__TPTRACE_LAST" ]; then
            __TPTRACE_PRIMED=1
            __TPTRACE_LAST=${BASH_REMATCH[1]}
            return 0
        fi
        __TPTRACE_LAST=${BASH_REMATCH[1]}
        logger -t tptrace -p user.info -- \
            "u=${__TPTRACE_USER} tty=${__TPTRACE_TTY:-none} pwd=${PWD} cmd=${BASH_REMATCH[2]}" 2>/dev/null
    fi
    __TPTRACE_PRIMED=1
    return 0
}

PROMPT_COMMAND="__tptrace_hook${PROMPT_COMMAND:+; ${PROMPT_COMMAND}}"
